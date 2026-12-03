(function () {
  // Click-to-load video (data saver mode)
  document.querySelectorAll('.playbtn').forEach(function (b) {
    b.addEventListener('click', function () {
      var f = document.createElement('iframe');
      f.src = b.dataset.src; f.title = b.dataset.title || 'Lesson video';
      f.setAttribute('allow', 'encrypted-media; picture-in-picture; fullscreen');
      f.setAttribute('allowfullscreen', ''); f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      b.parentNode.replaceChild(f, b);
    });
  });
  // Confirm dangerous actions
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
  });
  // Assessment: auto-save answers and run the countdown
  var quiz = document.getElementById('quiz');
  if (quiz) {
    var timer;
    quiz.addEventListener('change', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        fetch(quiz.dataset.save, { method: 'POST', body: new URLSearchParams(new FormData(quiz)), keepalive: true, credentials: 'same-origin' }).catch(function () {});
      }, 400);
    });
    var t = document.getElementById('timer');
    if (t && t.dataset.deadline) {
      var end = +t.dataset.deadline;
      var tick = function () {
        var left = Math.max(0, Math.round((end - Date.now()) / 1000));
        t.textContent = 'Time left: ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
        if (left <= 0) { clearInterval(iv); quiz.submit(); }
      };
      var iv = setInterval(tick, 1000); tick();
    }
  }
})();
