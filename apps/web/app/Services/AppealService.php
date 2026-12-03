<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\AppealLinkMail;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppealService
{
    public function __construct(
        private readonly AutoBanService $autoBan,
        private readonly SecurityLogService $securityLog,
        private readonly CryptoService $crypto
    ) {}

    public const TOKEN_VALID_MINUTES = 60;

    /**
     * Mails a one-time appeal link when the address belongs to a suspended or banned account.
     * Silent otherwise: the caller answers the same way in every case, so nothing about
     * registered addresses leaks. The raw token exists only inside the email.
     */
    public function requestAppealLink(string $email, string $correlationId): void
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 255 || ! SafeMail::canSendTokens()) {
            return;
        }

        $user = DB::table('users')->where('email', $email)->first();
        if ($user === null || ! in_array($user->status, ['suspended', 'banned'], true)) {
            return;
        }

        $rawToken = $this->crypto->generateRandomToken(32);
        $now = CarbonImmutable::now('UTC');

        DB::table('appeal_tokens')->insert([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'token_hash' => $this->crypto->sha256Hex($rawToken),
            'expires_at' => $now->addMinutes(self::TOKEN_VALID_MINUTES)->format('Y-m-d H:i:s.v'),
            'created_at' => $now->format('Y-m-d H:i:s.v'),
        ]);

        SafeMail::sendToken(
            $email,
            new AppealLinkMail(url('/banding?token='.$rawToken), self::TOKEN_VALID_MINUTES)
        );
    }

    /**
     * Files an appeal with a one-time token. The token is consumed and the appeal stored in one
     * transaction, so a rejected reason does not burn the token.
     *
     * @return array{id: string, userId: string, reason: string, status: string, createdAt: string}
     */
    public function submitAppealWithToken(string $rawToken, string $reason, string $correlationId): array
    {
        return DB::transaction(function () use ($rawToken, $reason, $correlationId): array {
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
            $hash = $this->crypto->sha256Hex($rawToken);

            // The conditional UPDATE makes the token usable exactly once, even under concurrent requests.
            $consumed = DB::update(
                'UPDATE appeal_tokens SET used_at = ? WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
                [$now, $hash, $now]
            );
            if ($consumed !== 1) {
                throw new AppErrorException(400, 'APPEAL_TOKEN_INVALID', 'Tautan banding tidak valid atau sudah kedaluwarsa.');
            }

            $userId = (string) DB::table('appeal_tokens')->where('token_hash', $hash)->value('user_id');

            return $this->submitAppeal($userId, $reason, $correlationId);
        });
    }

    /**
     * Submits an appeal for a suspended or banned account.
     *
     * @return array{id: string, userId: string, reason: string, status: string, createdAt: string}
     */
    public function submitAppeal(string $userId, string $reason, string $correlationId): array
    {
        $cleanReason = trim($reason);
        if (strlen($cleanReason) < 10) {
            throw new AppErrorException(
                422,
                'INVALID_APPEAL_REASON',
                'Alasan banding minimal terdiri dari 10 karakter.'
            );
        }

        $user = DB::table('users')->where('id', $userId)->first();
        if ($user === null) {
            throw new AppErrorException(404, 'USER_NOT_FOUND', 'Pengguna tidak ditemukan.');
        }

        if (! in_array($user->status, ['suspended', 'banned'], true)) {
            throw new AppErrorException(
                400,
                'ACCOUNT_NOT_SUSPENDED',
                'Akun Anda dalam status aktif dan tidak memerlukan permohonan banding.'
            );
        }

        // Check for existing pending appeal
        $existing = DB::table('account_appeals')
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->first();

        if ($existing !== null) {
            throw new AppErrorException(
                409,
                'APPEAL_ALREADY_PENDING',
                'Anda sudah memiliki permohonan banding yang sedang menunggu peninjauan.'
            );
        }

        $id = Str::uuid()->toString();
        $now = CarbonImmutable::now();

        DB::table('account_appeals')->insert([
            'id' => $id,
            'user_id' => $userId,
            'reason' => $cleanReason,
            'status' => 'pending',
            'reviewer_id' => null,
            'resolution_notes' => null,
            'correlation_id' => $correlationId,
            'created_at' => $now->format('Y-m-d H:i:s.v'),
            'resolved_at' => null,
        ]);

        $this->securityLog->logSecurityEvent(
            'appeal_submitted',
            'appeals',
            'medium',
            [
                'appeal_id' => $id,
                'user_id' => $userId,
                'reason_snippet' => substr($cleanReason, 0, 100),
            ],
            $correlationId,
            $userId
        );

        return [
            'id' => $id,
            'userId' => $userId,
            'reason' => $cleanReason,
            'status' => 'pending',
            'createdAt' => $now->toISOString(),
        ];
    }

    /**
     * Lists appeals, optionally filtered by class (for lecturers) and status.
     *
     * @return array<int, array{id: string, userId: string, userName: string, userEmail: string, suspensionReason: ?string, reason: string, status: string, reviewerName: ?string, resolutionNotes: ?string, createdAt: string, resolvedAt: ?string}>
     */
    public function listAppeals(?string $classId = null, ?string $status = null, bool $maskPii = false): array
    {
        $query = DB::table('account_appeals as a')
            ->join('users as u', 'a.user_id', '=', 'u.id')
            ->leftJoin('users as r', 'a.reviewer_id', '=', 'r.id')
            ->select([
                'a.id',
                'a.user_id',
                'u.full_name as user_name',
                'u.email as user_email',
                'u.research_pseudonym',
                'u.suspension_reason',
                'a.reason',
                'a.status',
                'r.full_name as reviewer_name',
                'a.resolution_notes',
                'a.created_at',
                'a.resolved_at',
            ]);

        if ($classId !== null) {
            $query->join('class_memberships as cm', 'u.id', '=', 'cm.user_id')
                ->where('cm.class_id', $classId);
        }

        if ($status !== null) {
            $query->where('a.status', $status);
        }

        $rows = $query->orderBy('a.created_at', 'desc')->get();

        return $rows->map(function ($row, int $idx) use ($maskPii): array {
            $displayName = $maskPii
                ? 'Mahasiswa #'.($idx + 1)
                : (string) $row->user_name;

            $displayEmail = $maskPii
                ? (is_string($row->research_pseudonym) && $row->research_pseudonym !== ''
                    ? $row->research_pseudonym.'@anon.kancil'
                    : 'mhs-'.substr((string) $row->user_id, 0, 8).'@anon.kancil')
                : (string) $row->user_email;

            return [
                'id' => (string) $row->id,
                'userId' => (string) $row->user_id,
                'userName' => $displayName,
                'userEmail' => $displayEmail,
                'suspensionReason' => $row->suspension_reason !== null ? (string) $row->suspension_reason : null,
                'reason' => (string) $row->reason,
                'status' => (string) $row->status,
                'reviewerName' => $row->reviewer_name !== null ? (string) $row->reviewer_name : null,
                'resolutionNotes' => $row->resolution_notes !== null ? (string) $row->resolution_notes : null,
                'createdAt' => CarbonImmutable::parse((string) $row->created_at)->toISOString(),
                'resolvedAt' => $row->resolved_at !== null ? CarbonImmutable::parse((string) $row->resolved_at)->toISOString() : null,
            ];
        })->values()->all();
    }

    /**
     * Reviews and resolves an appeal with either approval or rejection.
     *
     * @return array{id: string, status: string, resolutionNotes: ?string, resolvedAt: string}
     */
    public function reviewAppeal(
        string $appealId,
        string $reviewerId,
        string $decision,
        ?string $notes,
        string $correlationId
    ): array {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new AppErrorException(
                422,
                'INVALID_DECISION',
                'Keputusan banding hanya boleh bernilai approved atau rejected.'
            );
        }

        $appeal = DB::table('account_appeals')->where('id', $appealId)->first();
        if ($appeal === null) {
            throw new AppErrorException(404, 'APPEAL_NOT_FOUND', 'Permohonan banding tidak ditemukan.');
        }

        if ($appeal->status !== 'pending') {
            throw new AppErrorException(
                409,
                'APPEAL_ALREADY_RESOLVED',
                'Permohonan banding ini telah ditinjau sebelumnya.'
            );
        }

        $now = CarbonImmutable::now();

        DB::table('account_appeals')
            ->where('id', $appealId)
            ->update([
                'status' => $decision,
                'reviewer_id' => $reviewerId,
                'resolution_notes' => $notes,
                'resolved_at' => $now->format('Y-m-d H:i:s.v'),
            ]);

        if ($decision === 'approved') {
            $this->autoBan->unsuspendUser((string) $appeal->user_id, $reviewerId, $notes, $correlationId);
        }

        $this->securityLog->logAdminAudit(
            $reviewerId,
            'review_appeal',
            'account_appeal',
            $appealId,
            [
                'decision' => $decision,
                'notes' => $notes,
                'user_id' => (string) $appeal->user_id,
            ],
            $correlationId
        );

        return [
            'id' => $appealId,
            'status' => $decision,
            'resolutionNotes' => $notes,
            'resolvedAt' => $now->toISOString(),
        ];
    }
}
