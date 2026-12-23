/* 2ACE Seasons: countdown in the strip and a light falling effect (snow, confetti, leaves, hearts). */
(function () {
	'use strict';
	var cfg = window.ACESEAS || {};

	/* Countdown. */
	var count = document.querySelector('.aceseas-bar__count');
	if (count) {
		var end = parseInt(count.getAttribute('data-end'), 10);
		var pad = function (n) { return (n < 10 ? '0' : '') + n; };
		var tick = function () {
			var left = Math.floor((end - Date.now()) / 1000);
			if (left <= 0) { count.textContent = ''; return false; }
			var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
			count.textContent = (d > 0 ? d + ' d ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
			return true;
		};
		if (end && tick()) {
			var timer = setInterval(function () { if (!tick()) { clearInterval(timer); } }, 1000);
		}
	}

	/* Edge decorations: characters and objects in the side margins, only where there is room beside the content. */
	var items = cfg.decor || [];
	if (items.length) {
		var MARGIN = 6, FULL_ROOM = 70, PEEK_W = 64, MIN_SIDE = 40, SCALE = 0.55;
		/* Width of the page content, read from the theme's container so the pictures follow the layout. */
		var contentWidth = function () {
			var c = document.querySelector('.site-main .container') || document.querySelector('.container');
			if (!c) { return 1240; }
			var cs = window.getComputedStyle(c);
			return c.getBoundingClientRect().width - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
		};
		var layer = document.createElement('div');
		layer.className = 'aceseas-decor';
		layer.setAttribute('aria-hidden', 'true');
		document.body.appendChild(layer);
		var rt;
		var build = function () {
			var scrollbar = window.innerWidth - document.documentElement.clientWidth;
			var side = (window.innerWidth - scrollbar - contentWidth()) / 2; /* free margin on each side of the content */
			layer.innerHTML = '';
			layer.style.display = 'none';
			if (side < MIN_SIDE) { return; } /* really narrow screens: nothing */
			layer.style.display = '';
			var room = Math.floor(side - MARGIN * 2);
			var peek = room < FULL_ROOM; /* laptops: smaller pictures that peek in from the edge of the screen */
			items.forEach(function (it) {
				var w = peek ? Math.min(Math.round(it.w * SCALE), PEEK_W) : Math.min(Math.round(it.w * SCALE), room);
				['left', 'right'].forEach(function (s) {
					if (it.side !== 'both' && it.side !== s) { return; }
					var img = new Image();
					img.src = it.src;
					img.alt = '';
					img.decoding = 'async';
					img.draggable = false;
					img.style.width = w + 'px';
					img.style[s] = (peek ? -Math.max(0, w - Math.floor(side - 4)) : MARGIN) + 'px'; /* never over the content */
					img.style[it.pos === 'top' ? 'top' : 'bottom'] = '0';
					img.className = 'aceseas-decor__item' + (it.anim ? ' is-' + it.anim : '') + (it.side === 'both' && s === 'right' ? ' is-flipped' : '') + (it.pos === 'top' ? ' is-top' : '');
					layer.appendChild(img);
				});
			});
		};
		build();
		window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(build, 200); });
	}

	/* Effect: skipped for visitors who asked for less motion. */
	var effect = cfg.effect;
	if (!effect || effect === 'none') { return; }
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }

	var canvas = document.createElement('canvas');
	canvas.className = 'aceseas-fx';
	canvas.setAttribute('aria-hidden', 'true');
	document.body.appendChild(canvas);
	var ctx = canvas.getContext('2d');
	var w = 0, h = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);

	function resize() {
		w = window.innerWidth; h = window.innerHeight;
		canvas.width = w * dpr; canvas.height = h * dpr;
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
	}
	resize();
	window.addEventListener('resize', resize);

	var palettes = {
		snow: ['#ffffff'],
		confetti: ['#f50505', '#ffffff', '#f5b400', '#00a3ff', '#3fa34d'],
		leaves: ['#ff7a00', '#c25d00', '#7a3b00', '#ffb347'],
		hearts: ['#e11d63', '#ff6b9d', '#ffd1e0']
	};
	var colors = palettes[effect] || ['#ffffff'];
	var count_ = Math.max(18, Math.min(60, Math.round(w / 28)));
	var parts = [];

	function make(initial) {
		var size = effect === 'snow' ? 2 + Math.random() * 3 : 6 + Math.random() * 8;
		return {
			x: Math.random() * w,
			y: initial ? Math.random() * h : -20,
			s: size,
			vy: (effect === 'snow' ? 0.5 : 0.9) + Math.random() * 1.1,
			vx: (Math.random() - 0.5) * 0.6,
			a: Math.random() * Math.PI * 2,
			va: (Math.random() - 0.5) * 0.06,
			sway: Math.random() * 1.5 + 0.3,
			c: colors[Math.floor(Math.random() * colors.length)]
		};
	}
	for (var i = 0; i < count_; i++) { parts.push(make(true)); }

	function heart(x, y, s) {
		ctx.beginPath();
		ctx.moveTo(x, y + s * 0.3);
		ctx.bezierCurveTo(x, y - s * 0.3, x - s, y - s * 0.3, x - s, y + s * 0.3);
		ctx.bezierCurveTo(x - s, y + s * 0.8, x, y + s * 1.1, x, y + s * 1.4);
		ctx.bezierCurveTo(x, y + s * 1.1, x + s, y + s * 0.8, x + s, y + s * 0.3);
		ctx.bezierCurveTo(x + s, y - s * 0.3, x, y - s * 0.3, x, y + s * 0.3);
		ctx.fill();
	}

	function draw(p) {
		ctx.save();
		ctx.translate(p.x, p.y);
		ctx.rotate(p.a);
		ctx.fillStyle = p.c;
		ctx.globalAlpha = effect === 'snow' ? 0.85 : 0.9;
		if (effect === 'snow') {
			ctx.beginPath(); ctx.arc(0, 0, p.s, 0, Math.PI * 2); ctx.fill();
		} else if (effect === 'confetti') {
			ctx.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2);
		} else if (effect === 'leaves') {
			ctx.beginPath(); ctx.ellipse(0, 0, p.s, p.s / 2, 0, 0, Math.PI * 2); ctx.fill();
		} else {
			heart(0, -p.s / 2, p.s / 2);
		}
		ctx.restore();
	}

	var running = true, last = 0;
	function frame(t) {
		if (!running) { return; }
		if (t - last > 30) { /* about 30 frames a second is plenty and light on phones */
			last = t;
			ctx.clearRect(0, 0, w, h);
			for (var i = 0; i < parts.length; i++) {
				var p = parts[i];
				p.y += p.vy;
				p.x += p.vx + Math.sin((p.y + i * 20) / 40) * p.sway * 0.4;
				p.a += p.va;
				if (p.y > h + 20 || p.x < -30 || p.x > w + 30) { parts[i] = make(false); continue; }
				draw(p);
			}
		}
		requestAnimationFrame(frame);
	}
	document.addEventListener('visibilitychange', function () {
		running = !document.hidden;
		if (running) { requestAnimationFrame(frame); }
	});
	requestAnimationFrame(frame);
})();
