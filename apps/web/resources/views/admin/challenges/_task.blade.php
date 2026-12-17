{{-- One task. $i is the index, $n the shown number; both are placeholders inside the template. --}}
@php
  $type = old("tasks.$i.type", $task['type']);
@endphp
          <div class="task-card bg-slate-950/60 border border-slate-800 rounded-lg p-4 space-y-3" data-task-row id="taskRow{{ $n }}">
            @if ($edit)
              <input type="hidden" name="tasks[{{ $i }}][origin]" value="{{ old("tasks.$i.origin", is_int($i) && isset($edit['tasks'][$i]) ? $n : 0) }}" />
            @endif
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-white font-mono">Tugas <span data-task-number>{{ $n }}</span></span>
              <div class="flex items-center gap-3">
                <label for="taskType{{ $n }}" class="text-[11px] text-slate-400">Tipe:</label>
                @if ($locked)
                  <input type="hidden" name="tasks[{{ $i }}][type]" value="{{ $task['type'] }}" />
                @endif
                <select id="taskType{{ $n }}" name="tasks[{{ $i }}][type]" @disabled($locked) class="bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1">
                  <option value="text" @selected(in_array($type, ['text', 'teks'], true))>Teks / Identifikasi</option>
                  <option value="flag" @selected($type === 'flag')>Flag Dinamis</option>
                  <option value="angka_acak" @selected($type === 'angka_acak')>Angka Acak</option>
                </select>

                <label for="taskPoints{{ $n }}" class="text-[11px] text-slate-400">Poin:</label>
                <input type="number" id="taskPoints{{ $n }}" name="tasks[{{ $i }}][base_points]" value="{{ old("tasks.$i.base_points", $task['base_points']) }}" min="10" max="100" @readonly($locked) class="w-16 bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1" />
                @unless ($locked)
                  <button type="button" data-task-remove class="text-[11px] text-rose-300 hover:text-rose-200 disabled:opacity-40">Hapus</button>
                @endunless
              </div>
            </div>

            <div>
              <label for="taskQ{{ $n }}" class="block text-[11px] text-slate-400 mb-1">Pertanyaan Tugas <span data-task-number>{{ $n }}</span></label>
              <input type="text" name="tasks[{{ $i }}][question]" id="taskQ{{ $n }}" required value="{{ old("tasks.$i.question", $task['question']) }}" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
            </div>

            <div>
              <label for="taskKey{{ $n }}" class="block text-[11px] text-slate-400 mb-1">Kunci Jawaban (wajib untuk menerbitkan; huruf besar dan kecil dianggap sama)</label>
              <input type="text" name="tasks[{{ $i }}][expected_answer]" id="taskKey{{ $n }}" maxlength="255" autocomplete="off" value="{{ old("tasks.$i.expected_answer") }}"
                     placeholder="{{ $task['has_key'] ? 'Sudah tersimpan. Kosongkan bila tidak diganti.' : '' }}" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
            </div>

            <div class="space-y-2 pt-2 border-t border-slate-800/80">
              <div class="text-[11px] font-semibold text-slate-400">Petunjuk Bertingkat (Potongan 10%, 25%, 40%):</div>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                @foreach ([[10, 'Konsep', 'text-emerald-400'], [25, 'Arah', 'text-sky-400'], [40, 'Langkah', 'text-amber-400']] as $h => [$cut, $label, $color])
                  <div>
                    <label for="task{{ $n }}H{{ $h + 1 }}" class="text-[10px] {{ $color }} font-mono">Petunjuk {{ $h + 1 }} ({{ $cut }}% - {{ $label }})</label>
                    <input type="hidden" name="tasks[{{ $i }}][hints][{{ $h }}][deduction_percent]" value="{{ $cut }}" />
                    <textarea name="tasks[{{ $i }}][hints][{{ $h }}][content]" id="task{{ $n }}H{{ $h + 1 }}" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5">{{ old("tasks.$i.hints.$h.content", $task['hints'][$h] ?? '') }}</textarea>
                  </div>
                @endforeach
              </div>
            </div>
          </div>
