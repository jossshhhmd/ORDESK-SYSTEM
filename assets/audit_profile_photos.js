/* Audit photo crop: delegated handlers also support the Directory drawer. */
(function () {
  'use strict';
  var MAX_SIDE = 1024, MAX_BYTES = 2097152;
  var states = new WeakMap();

  function form(el) { return el && el.closest ? el.closest('[data-aph-form]') : null; }
  function status(f, text) { var s = f.querySelector('.aph-status'); if (s) s.textContent = text || ''; }
  function release(f, s) {
    if (!s) return;
    if (s.url) { URL.revokeObjectURL(s.url); s.url = null; }
    var c = f.querySelector('[data-aph-crop]');
    var pointer = s.pointer; s.pointer = null;
    if (pointer != null && c.hasPointerCapture(pointer)) c.releasePointerCapture(pointer);
    if (states.get(f) === s) c.classList.toggle('aph-dragging', false);
  }
  function reset(f) {
    release(f, states.get(f)); states.delete(f);
    f.reset();
    var p = f.querySelector('.aph-preview'); if (p) p.hidden = true;
    f.querySelector('[type=submit]').disabled = true;
    f.querySelector('[data-aph-cancel]').hidden = true;
    status(f, '');
  }
  function current(f, s) { return f.isConnected && states.get(f) === s; }
  function draw(f, s) {
    var c = f.querySelector('[data-aph-crop]'), g = c.getContext('2d');
    s.x = Math.max(0, Math.min(s.source.width - s.side, s.x));
    s.y = Math.max(0, Math.min(s.source.height - s.side, s.y));
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
    g.drawImage(s.source, s.x, s.y, s.side, s.side, 0, 0, c.width, c.height);
    var maxX = s.source.width - s.side, maxY = s.source.height - s.side;
    f.querySelector('[data-aph-position]').textContent = maxX || maxY
      ? 'Crop position: ' + (maxX ? Math.round(s.x / maxX * 100) : 50) + '% across, ' + (maxY ? Math.round(s.y / maxY * 100) : 50) + '% down.'
      : 'Square picture: already centered; no movement needed.';
  }
  function center(f, s) {
    s.x = (s.source.width - s.side) / 2; s.y = (s.source.height - s.side) / 2; draw(f, s);
  }
  function failed(f, s, text) {
    if (!current(f, s)) return;
    s.saving = false; s.ready = false;
    f.querySelector('[type=submit]').disabled = !s.source;
    status(f, text);
  }
  function replaceFile(input, blob) {
    try {
      var dt = new DataTransfer();
      dt.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
      input.files = dt.files;
      return input.files.length === 1 && input.files[0].name === 'photo.jpg' && input.files[0].size === blob.size;
    } catch (e) { return false; }
  }

  document.addEventListener('change', function (e) {
    var input = e.target, f = form(input);
    if (!f || input.type !== 'file') return;
    var file = input.files && input.files[0];
    release(f, states.get(f)); states.delete(f);
    if (!file) { reset(f); return; }
    f.querySelector('.aph-preview').hidden = true;
    f.querySelector('[data-aph-cancel]').hidden = false;
    status(f, '');
    f.querySelector('[type=submit]').disabled = true;
    if (!/\.(jpe?g|png|webp)$/i.test(file.name) || (file.type && !/^image\/(jpeg|png|webp)$/.test(file.type))) {
      status(f, 'Use a JPG, PNG or WebP picture.'); return;
    }
    var s = { source: null, pointer: null, saving: false, ready: false }, img = new Image();
    states.set(f, s); s.url = URL.createObjectURL(file);
    img.onload = function () {
      release(f, s);
      if (!current(f, s)) return;
      try {
        var scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
        var c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(img.naturalWidth * scale)); c.height = Math.max(1, Math.round(img.naturalHeight * scale));
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
        s.source = c; s.side = Math.min(c.width, c.height); center(f, s);
        f.querySelector('.aph-preview').hidden = false;
        f.querySelector('[type=submit]').disabled = false;
      } catch (err) { reset(f); status(f, 'This picture could not be prepared. Choose another picture.'); }
    };
    img.onerror = function () { release(f, s); if (current(f, s)) { reset(f); status(f, 'This file could not be read as a picture. Use JPG, PNG or WebP.'); } };
    img.src = s.url;
  });

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-aph-cancel]');
    if (b) { reset(form(b)); return; }
    b = e.target.closest && e.target.closest('[data-aph-reset]');
    var f = form(b), s = f && states.get(f);
    if (s && s.source && !s.saving) center(f, s);
  });

  function editor(e) {
    var c = e.target.closest && e.target.closest('[data-aph-crop]'), f = form(c), s = f && states.get(f);
    return s && s.source && !s.saving ? { c: c, f: f, s: s } : null;
  }
  document.addEventListener('pointerdown', function (e) {
    var a = editor(e); if (!a || e.button !== 0 || a.s.pointer != null) return;
    e.preventDefault(); a.c.focus(); a.s.pointer = e.pointerId; a.s.px = e.clientX; a.s.py = e.clientY;
    a.c.setPointerCapture(e.pointerId); a.c.classList.toggle('aph-dragging', true);
  });
  document.addEventListener('pointermove', function (e) {
    var a = editor(e); if (!a || a.s.pointer !== e.pointerId) return;
    var scale = a.s.side / a.c.getBoundingClientRect().width;
    a.s.x -= (e.clientX - a.s.px) * scale; a.s.y -= (e.clientY - a.s.py) * scale;
    a.s.px = e.clientX; a.s.py = e.clientY; draw(a.f, a.s);
  });
  function endPointer(e) {
    var a = editor(e); if (a && a.s.pointer === e.pointerId) release(a.f, a.s);
  }
  document.addEventListener('pointerup', endPointer);
  document.addEventListener('pointercancel', endPointer);
  document.addEventListener('lostpointercapture', endPointer);
  document.addEventListener('keydown', function (e) {
    var a = editor(e); if (!a || !/^Arrow(Left|Right|Up|Down)$/.test(e.key)) return;
    e.preventDefault(); var step = a.s.side * (e.shiftKey ? 0.1 : 0.01);
    if (e.key === 'ArrowLeft') a.s.x += step;
    if (e.key === 'ArrowRight') a.s.x -= step;
    if (e.key === 'ArrowUp') a.s.y += step;
    if (e.key === 'ArrowDown') a.s.y -= step;
    draw(a.f, a.s);
  });

  document.addEventListener('submit', function (e) {
    var f = form(e.target); if (!f) return;
    var s = states.get(f), btn = f.querySelector('[type=submit]');
    if (s && s.ready) { s.ready = false; btn.disabled = true; status(f, 'Saving picture...'); return; }
    e.preventDefault();
    if (!s || !s.source || s.saving) return;
    release(f, s); s.saving = true; btn.disabled = true; status(f, 'Preparing picture...');
    try {
      f.querySelector('[data-aph-crop]').toBlob(function (blob) {
        if (!current(f, s)) return;
        if (!blob || !blob.size || blob.size > MAX_BYTES || !replaceFile(f.querySelector('input[type=file]'), blob)) {
          failed(f, s, 'This browser could not prepare the positioned picture. Try another current browser.'); return;
        }
        try {
          if (!f.checkValidity()) { failed(f, s, 'Select a picture again before saving.'); return; }
          s.ready = true; btn.disabled = false; f.requestSubmit(btn);
        } catch (err) { failed(f, s, 'This browser could not submit the positioned picture. Try another current browser.'); }
      }, 'image/jpeg', 0.9);
    } catch (err) { failed(f, s, 'This picture could not be prepared. Try another picture.'); }
  });

  // Image error events do not bubble, so use capture to fall back to initials.
  document.addEventListener('error', function (e) {
    var img = e.target;
    if (!img || img.tagName !== 'IMG' || !img.hasAttribute('data-aph-employee')) return;
    img.replaceWith(document.createTextNode(img.getAttribute('data-initials') || ''));
  }, true);
})();
