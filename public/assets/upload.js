/* Client-side checks are only for a friendlier experience.
   The server re-checks everything and is the real authority. */
(function () {
  'use strict';
  var form = document.getElementById('upload-form');
  var input = document.getElementById('photos');
  var errorBox = document.getElementById('client-error');
  var maxFiles = parseInt(input.dataset.maxFiles, 10);
  var maxBytes = parseInt(input.dataset.maxBytes, 10);
  var allowed = ['image/jpeg', 'image/png', 'image/webp'];

  function check() {
    var problems = [];
    var files = Array.prototype.slice.call(input.files || []);
    // getElementById, not form.name: form.name is easy to confuse with the form's own name attribute.
    var nameEl = document.getElementById('name');
    var emailEl = document.getElementById('email');
    if (!nameEl.value.trim()) problems.push('Please enter your name.');
    if (!emailEl.value || !emailEl.checkValidity()) problems.push('Please enter a valid email.');
    if (files.length === 0) problems.push('Please choose at least one photo.');
    if (files.length > maxFiles) problems.push('Choose at most ' + maxFiles + ' photos.');
    files.forEach(function (f) {
      if (allowed.indexOf(f.type) === -1) problems.push(f.name + ' is not a JPEG, PNG or WebP image.');
      if (f.size > maxBytes) problems.push(f.name + ' is larger than ' + Math.round(maxBytes / 1048576) + ' MB.');
    });
    if (!form.querySelector('input[name=consent]').checked) problems.push('Please tick the consent box.');
    return problems;
  }

  form.addEventListener('submit', function (ev) {
    var problems = check();
    if (problems.length) {
      ev.preventDefault();
      errorBox.textContent = problems.join(' ');
      errorBox.hidden = false;
      return;
    }
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    btn.textContent = 'Uploading…';
  });
})();
