{{-- One task. $i is the index, $n the shown number; both are placeholders inside the template. --}}
<fieldset class="panel form-stack" data-task-row id="taskRow{{ $n }}">
  <legend class="heading-md">Tugas <span data-task-number>{{ $n }}</span></legend>
  <input type="hidden" name="tasks[{{ $i }}][type]" value="teks" />
  <input type="hidden" name="tasks[{{ $i }}][origin]" value="{{ old("tasks.$i.origin", isset($task['has_key']) ? $n : 0) }}" />

  <div class="form-field">
    <label class="form-label" for="taskQ{{ $n }}">Pertanyaan</label>
    <textarea class="form-input" id="taskQ{{ $n }}" name="tasks[{{ $i }}][question]" rows="2" maxlength="1000" required>{{ old("tasks.$i.question", $task['question'] ?? '') }}</textarea>
  </div>

  <div class="form-field">
    <label class="form-label" for="taskKey{{ $n }}">Kunci jawaban (huruf besar dan kecil dianggap sama)</label>
    <input class="form-input" type="text" id="taskKey{{ $n }}" name="tasks[{{ $i }}][expected_answer]" maxlength="255" autocomplete="off"
           value="{{ old("tasks.$i.expected_answer") }}" placeholder="{{ ($task['has_key'] ?? false) ? 'Sudah tersimpan. Kosongkan bila tidak diganti.' : '' }}" />
  </div>

  <div class="form-field">
    <label class="form-label" for="taskPoints{{ $n }}">Poin (10 sampai 100)</label>
    <input class="form-input" type="number" id="taskPoints{{ $n }}" name="tasks[{{ $i }}][base_points]" min="10" max="100" required
           value="{{ old("tasks.$i.base_points", $task['base_points'] ?? 30) }}" @readonly($locked) />
  </div>

  @foreach ([[10, 'Konsep'], [25, 'Arah'], [40, 'Langkah']] as $h => [$cut, $label])
    <div class="form-field">
      <label class="form-label" for="task{{ $n }}H{{ $h + 1 }}">Petunjuk {{ $h + 1 }}: {{ $label }} (potongan {{ $cut }}%)</label>
      <input type="hidden" name="tasks[{{ $i }}][hints][{{ $h }}][deduction_percent]" value="{{ $cut }}" />
      <textarea class="form-input" id="task{{ $n }}H{{ $h + 1 }}" name="tasks[{{ $i }}][hints][{{ $h }}][content]" rows="2" minlength="15" maxlength="1000" required>{{ old("tasks.$i.hints.$h.content", $task['hints'][$h] ?? '') }}</textarea>
    </div>
  @endforeach

  @unless ($locked)
    <div><button type="button" class="btn-secondary btn-sm" data-task-remove>Hapus tugas ini</button></div>
  @endunless
</fieldset>
