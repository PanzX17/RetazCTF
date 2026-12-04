// Add and remove task rows on the admin challenge form and the lecturer quiz form.
// Rows are renumbered so the server always receives tasks[0..n-1].
(function () {
  var list = document.querySelector('[data-task-list]');
  var template = document.querySelector('template[data-task-template]');
  if (!list || !template) return;

  var addButton = document.querySelector('[data-task-add]');
  var max = Number(list.getAttribute('data-max')) || 10;
  var idPattern = /^(taskType|taskPoints|taskQ|taskKey|task)(\d+|__n__)/;

  function rows() {
    return list.querySelectorAll('[data-task-row]');
  }

  function renumber() {
    var all = rows();
    all.forEach(function (row, index) {
      var number = index + 1;
      row.id = 'taskRow' + number;
      row.querySelectorAll('[name]').forEach(function (el) {
        el.name = el.name.replace(/^tasks\[[^\]]*\]/, 'tasks[' + index + ']');
      });
      row.querySelectorAll('[id]').forEach(function (el) {
        el.id = el.id.replace(idPattern, '$1' + number);
      });
      row.querySelectorAll('label[for]').forEach(function (el) {
        el.htmlFor = el.htmlFor.replace(idPattern, '$1' + number);
      });
      row.querySelectorAll('[data-task-number]').forEach(function (el) {
        el.textContent = number;
      });
      var remove = row.querySelector('[data-task-remove]');
      if (remove) remove.disabled = all.length === 1;
    });
    if (addButton) addButton.disabled = all.length >= max;
  }

  function add() {
    if (rows().length >= max) return;
    list.appendChild(template.content.cloneNode(true));
    renumber();
  }

  if (addButton) addButton.addEventListener('click', add);
  list.addEventListener('click', function (event) {
    var button = event.target.closest('[data-task-remove]');
    if (!button || rows().length === 1) return;
    button.closest('[data-task-row]').remove();
    renumber();
  });

  // Used when an AI draft brings a different number of tasks than the form shows.
  window.taskRows = {
    setCount: function (count) {
      var wanted = Math.min(Math.max(count, 1), max);
      while (rows().length < wanted) add();
      while (rows().length > wanted) list.lastElementChild.remove();
      renumber();
    }
  };

  renumber();
})();
