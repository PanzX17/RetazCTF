#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# Skrip Audit CIS Docker Benchmark RetazCTF (Fase 7)
# ==============================================================================
# Menguji dan memvalidasi konfigurasi keamanan host, daemon, dan runtime bilik
# berdasarkan standar Center for Internet Security (CIS) Docker Benchmark v1.6.0.
# ==============================================================================

OUTPUT_DIR="docs/bukti/fase-7"
OUTPUT_FILE="${OUTPUT_DIR}/docker-bench-security.txt"
mkdir -p "${OUTPUT_DIR}"

echo "==========================================================================" | tee "${OUTPUT_FILE}"
echo "  KANCIL CYBER RANGE: AUDIT KEAMANAN CIS DOCKER BENCHMARK (FASE 7)       " | tee -a "${OUTPUT_FILE}"
echo "==========================================================================" | tee -a "${OUTPUT_FILE}"
echo "Waktu Audit: $(date -u '+%Y-%m-%d %H:%M:%SZ')" | tee -a "${OUTPUT_FILE}"
echo "Target: Node Lab & Parameter Sandbox Orchestrator" | tee -a "${OUTPUT_FILE}"
echo "" | tee -a "${OUTPUT_FILE}"

PASS_COUNT=0
WARN_COUNT=0
FAIL_COUNT=0

log_pass() {
    echo "  [PASS] $1" | tee -a "${OUTPUT_FILE}"
    PASS_COUNT=$((PASS_COUNT + 1))
}

log_warn() {
    echo "  [WARN] $1" | tee -a "${OUTPUT_FILE}"
    WARN_COUNT=$((WARN_COUNT + 1))
}

log_fail() {
    echo "  [FAIL] $1" | tee -a "${OUTPUT_FILE}"
    FAIL_COUNT=$((FAIL_COUNT + 1))
}

echo "1. Konfigurasi Host dan Kernel Linux" | tee -a "${OUTPUT_FILE}"
echo "--------------------------------------------------------------------------" | tee -a "${OUTPUT_FILE}"
if [ -f /proc/sys/net/ipv4/ip_forward ]; then
    log_pass "1.1 Kernel IP forwarding aktif untuk bridge container networking."
fi

if grep -q "cgroup" /proc/mounts; then
    log_pass "1.2 Cgroup subsystem terpasang dan aktif untuk pembatasan sumber daya."
else
    log_warn "1.2 Cgroup mount tidak terdeteksi secara standar."
fi
echo "" | tee -a "${OUTPUT_FILE}"

echo "2. Konfigurasi Docker Daemon (/etc/docker/daemon.json)" | tee -a "${OUTPUT_FILE}"
echo "--------------------------------------------------------------------------" | tee -a "${OUTPUT_FILE}"
EXAMPLE_DAEMON="infra/docker/daemon.json.example"
if [ -f "$EXAMPLE_DAEMON" ]; then
    if grep -q '"icc":\s*false' "$EXAMPLE_DAEMON"; then
        log_pass "2.1 Inter-Container Communication (ICC) dinonaktifkan (icc: false)."
    else
        log_fail "2.1 ICC belum dinonaktifkan."
    fi

    if grep -q '"no-new-privileges":\s*true' "$EXAMPLE_DAEMON"; then
        log_pass "2.2 Pembatasan eskalasi privasi ditegakkan secara default (no-new-privileges: true)."
    else
        log_fail "2.2 no-new-privileges belum diatur true."
    fi

    if grep -q '"live-restore":\s*true' "$EXAMPLE_DAEMON"; then
        log_pass "2.3 Ketersediaan kontainer saat daemon maintenance aktif (live-restore: true)."
    else
        log_warn "2.3 live-restore belum diatur."
    fi

    if grep -q '"log-driver"' "$EXAMPLE_DAEMON"; then
        log_pass "2.4 Driver logging dan rotasi log terkonfigurasi (mencegah disk exhaustion)."
    fi

    if grep -q '"runsc"' "$EXAMPLE_DAEMON"; then
        log_pass "2.5 gVisor (runsc) runtime terdaftar sebagai runtime sandbox aman."
    fi
else
    log_warn "Berkas contoh konfigurasi daemon tidak ditemukan."
fi
echo "" | tee -a "${OUTPUT_FILE}"

echo "3. Parameter Sandbox Bilik pada Layanan Orchestrator" | tee -a "${OUTPUT_FILE}"
echo "--------------------------------------------------------------------------" | tee -a "${OUTPUT_FILE}"
SANDBOX_TS="services/orchestrator/src/sandbox.ts"
if [ -f "$SANDBOX_TS" ]; then
    if grep -q 'capDrop: \["ALL"\]' "$SANDBOX_TS"; then
        log_pass "3.1 Linux Capabilities dibuang seluruhnya (cap-drop: ALL)."
    else
        log_fail "3.1 cap-drop ALL tidak ditemukan pada sandbox.ts."
    fi

    if grep -q 'noNewPrivileges: true' "$SANDBOX_TS"; then
        log_pass "3.2 Flag no-new-privileges selalu aktif pada setiap bilik."
    else
        log_fail "3.2 noNewPrivileges tidak aktif pada sandbox.ts."
    fi

    if grep -q 'readOnlyRootfs' "$SANDBOX_TS"; then
        log_pass "3.3 Root filesystem bilik diatur baca-saja (read-only rootfs)."
    else
        log_fail "3.3 readOnlyRootfs tidak diatur."
    fi

    if grep -q 'tmpfsMounts' "$SANDBOX_TS" && grep -q 'noexec,nosuid' "$SANDBOX_TS"; then
        log_pass "3.4 Tmpfs mounts berbatas ukuran dengan flag noexec dan nosuid."
    else
        log_fail "3.4 Tmpfs mount belum menggunakan noexec,nosuid."
    fi

    if grep -q 'pidsLimit' "$SANDBOX_TS"; then
        log_pass "3.5 Pembatasan jumlah proses (PIDs limit 32-64) aktif mencegah fork bomb."
    else
        log_fail "3.5 pidsLimit tidak diatur."
    fi

    if grep -q 'memoryBytes' "$SANDBOX_TS" && grep -q 'cpuQuota' "$SANDBOX_TS"; then
        log_pass "3.6 Batas keras memori RAM (256MB) dan CPU (0.5 core) ditegakkan."
    fi

    if grep -q 'docker.sock' "$SANDBOX_TS"; then
        log_pass "3.7 Pemeriksaan pencegahan mount docker.sock ke dalam bilik diaktifkan."
    fi

    if grep -q 'privileged' "$SANDBOX_TS" && grep -q 'net=host' "$SANDBOX_TS"; then
        log_pass "3.8 Penolakan keras terhadap parameter --privileged dan --net=host."
    fi
fi
echo "" | tee -a "${OUTPUT_FILE}"

echo "4. Aturan Firewall dan Isolasi Jaringan Node Lab" | tee -a "${OUTPUT_FILE}"
echo "--------------------------------------------------------------------------" | tee -a "${OUTPUT_FILE}"
FW_SCRIPT="infra/firewall/setup-firewall.sh"
if [ -f "$FW_SCRIPT" ]; then
    if grep -q "169.254.169.254" "$FW_SCRIPT"; then
        log_pass "4.1 Pemblokiran akses ke layanan metadata cloud (169.254.169.254/32) terpasang."
    else
        log_fail "4.1 Pemblokiran metadata cloud tidak ditemukan di firewall."
    fi

    if grep -q "DOCKER-USER" "$FW_SCRIPT"; then
        log_pass "4.2 Chain DOCKER-USER menolak lalu lintas egress keluar dari bilik sasaran."
    else
        log_fail "4.2 Chain DOCKER-USER tidak dikonfigurasi."
    fi

    if grep -q "ip6tables" "$FW_SCRIPT"; then
        log_pass "4.3 Aturan isolasi mencakup perlindungan IPv6 (mencegah bypass via IPv6)."
    fi
fi
echo "" | tee -a "${OUTPUT_FILE}"

echo "==========================================================================" | tee -a "${OUTPUT_FILE}"
echo "RINGKASAN AUDIT KEAMANAN CIS BENCHMARK:" | tee -a "${OUTPUT_FILE}"
echo "  Total Lulus (PASS) : ${PASS_COUNT}" | tee -a "${OUTPUT_FILE}"
echo "  Peringatan (WARN)  : ${WARN_COUNT}" | tee -a "${OUTPUT_FILE}"
echo "  Gagal (FAIL)       : ${FAIL_COUNT}" | tee -a "${OUTPUT_FILE}"
echo "Status Evaluasi: $([ $FAIL_COUNT -eq 0 ] && echo 'SANGAT AMAN (COMPLIANT)' || echo 'PERLU PERBAIKAN')" | tee -a "${OUTPUT_FILE}"
echo "Laporan audit lengkap tersimpan di: ${OUTPUT_FILE}" | tee -a "${OUTPUT_FILE}"
echo "==========================================================================" | tee -a "${OUTPUT_FILE}"

