/* Display loop: poll the queue, play each visitor's new photos then their earlier ones. */
(function () {
  'use strict';

  var cfg = window.SLIDESHOW_CONFIG;
  var queue = [];          // visitors waiting to be shown (FIFO = upload order)
  var seen = {};           // upload_id -> true, de-duplicates the server's look-back window
  var cursor = null;
  var playing = false;

  var idle = document.getElementById('idle');
  var stage = document.getElementById('stage');
  var slide = document.getElementById('slide');
  var caption = document.getElementById('caption');
  var status = document.getElementById('status');

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  // Load an image fully before showing it; resolves null if it fails
  // (e.g. the visitor deleted it while it was waiting in the queue).
  function preload(src) {
    return new Promise(function (resolve) {
      var im = new Image();
      im.onload = function () { resolve(src); };
      im.onerror = function () { resolve(null); };
      im.src = src;
    });
  }

  function updateStatus(ok) {
    var waiting = queue.length;
    status.textContent = (ok ? '' : '⚠ reconnecting… ') + (waiting ? waiting + ' up next' : '');
  }

  async function poll() {
    var ok = true;
    try {
      var url = 'api/queue.php?key=' + encodeURIComponent(cfg.key);
      if (cursor !== null) url += '&after=' + cursor;
      var res = await fetch(url, { cache: 'no-store' });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      var data = await res.json();
      cursor = data.cursor;
      data.items.forEach(function (item) {
        if (seen[item.upload_id]) return;
        seen[item.upload_id] = true;
        queue.push(item);
      });
    } catch (e) {
      ok = false; // network blip / server restart: keep showing what we have and retry
    }
    updateStatus(ok);
    if (!playing && queue.length) play();
    setTimeout(poll, cfg.pollSeconds * 1000);
  }

  function show(src, text) {
    idle.hidden = true;
    stage.hidden = false;
    slide.classList.remove('visible');
    // Let the fade-out apply before swapping the image.
    setTimeout(function () {
      slide.src = src;
      caption.textContent = text; // textContent, never innerHTML: names are user input
      slide.classList.add('visible');
    }, 50);
  }

  async function play() {
    playing = true;
    while (queue.length) {
      var item = queue.shift();
      updateStatus(true);
      var slides = item.new_photos.map(function (u) {
        return { url: u, text: (item.is_returning ? 'Welcome back, ' : 'Welcome, ') + item.name + '!' };
      }).concat(item.previous_photos.map(function (u) {
        return { url: u, text: item.name + ' · from an earlier visit' };
      }));

      for (var i = 0; i < slides.length; i++) {
        var src = await preload(slides[i].url);
        if (!src) continue;
        show(src, slides[i].text);
        await sleep(cfg.displaySeconds * 1000);
      }
    }
    stage.hidden = true;
    idle.hidden = false;
    playing = false;
  }

  document.getElementById('fullscreen').addEventListener('click', function () {
    var el = document.documentElement;
    if (el.requestFullscreen) el.requestFullscreen();
  });

  poll();
})();
