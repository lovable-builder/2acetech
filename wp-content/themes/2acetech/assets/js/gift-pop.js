/**
 * Free gift, the fun part.
 *
 * - After each add to cart: a card at the bottom with an animated bar ("45 zł more to your gift").
 * - The moment the cart reaches the value: a celebration. A gift box shakes, the lid pops off,
 *   confetti flies and the secret gift rises out of the box with its name. Shown once per gift.
 *
 * The cart state comes from the Store API (extensions.ace_gift, see inc/free-gift.php), read only
 * when the visitor has something in the cart. Text is Polish on purpose: the shop is Polish only.
 */
(() => {
	'use strict';

	const cfg = window.aceGiftPop || {};
	if (!cfg.api) return;

	const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const SEEN = 'ace_gift_seen'; // localStorage: id of the gift already revealed.
	const PREV = 'ace_gift_prev'; // sessionStorage: progress (0-100) last shown.

	const get = (s, k) => { try { return s.getItem(k); } catch (e) { return null; } };
	const put = (s, k, v) => { try { if (v === null) s.removeItem(k); else s.setItem(k, v); } catch (e) { /* private mode */ } };
	const hasCart = () => /(?:^|;\s*)woocommerce_items_in_cart=1/.test(document.cookie);
	const el = (tag, cls, text) => {
		const n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text) n.textContent = text;
		return n;
	};
	const GIFT_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zm0 0h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg>';
	const X_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>';

	/* Progress card ------------------------------------------------------ */
	let card = null;
	let cardTimer = 0;

	const hideCard = () => {
		if (!card) return;
		const c = card;
		card = null;
		clearTimeout(cardTimer);
		c.classList.add('is-leaving');
		setTimeout(() => c.remove(), reduce ? 0 : 320);
	};

	const progress = (st, from) => {
		if (card) { card.remove(); card = null; }
		const to = Math.max(4, Math.min(100, st.pct | 0));
		const c = el('div', 'gift-prog');
		c.setAttribute('role', 'status');

		const icon = el('span', 'gift-prog__icon');
		icon.innerHTML = GIFT_SVG;
		c.appendChild(icon);

		const body = el('div', 'gift-prog__body');
		const title = el('p', 'gift-prog__title');
		title.append(to >= 75 ? 'Już prawie! Brakuje tylko ' : 'Brakuje Ci jeszcze ');
		title.appendChild(el('b', '', st.left));
		title.append(' do prezentu');
		body.appendChild(title);
		body.appendChild(el('p', 'gift-prog__text', 'Prezent-niespodzianka czeka. Dodamy go do koszyka sami.'));
		const bar = el('span', 'gift-prog__bar');
		bar.setAttribute('aria-hidden', 'true');
		const fill = el('span', 'gift-prog__fill');
		fill.style.width = Math.max(0, Math.min(to, from | 0)) + '%';
		bar.appendChild(fill);
		const goal = el('span', 'gift-prog__goal');
		goal.innerHTML = GIFT_SVG;
		bar.appendChild(goal);
		body.appendChild(bar);
		c.appendChild(body);

		const x = el('button', 'gift-prog__x');
		x.type = 'button';
		x.setAttribute('aria-label', 'Zamknij');
		x.innerHTML = X_SVG;
		x.addEventListener('click', hideCard);
		c.appendChild(x);

		document.body.appendChild(c);
		card = c;
		// Two frames so the bar grows from the old value to the new one.
		requestAnimationFrame(() => requestAnimationFrame(() => { fill.style.width = to + '%'; }));
		cardTimer = setTimeout(hideCard, 6500);
	};

	/* Confetti ----------------------------------------------------------- */
	const confetti = (canvas) => {
		const ctx = canvas.getContext && canvas.getContext('2d');
		if (!ctx) return;
		const dpr = Math.min(2, window.devicePixelRatio || 1);
		const W = window.innerWidth;
		const H = window.innerHeight;
		canvas.width = W * dpr;
		canvas.height = H * dpr;
		ctx.scale(dpr, dpr);
		const colors = ['#e30613', '#ffd34d', '#ffffff', '#ff7a00', '#ff4d8d', '#4dd0ff'];
		const parts = [];
		const add = (n, x, y, vx, vy, spread) => {
			for (let i = 0; i < n; i++) {
				const a = Math.random() * Math.PI * 2;
				const s = Math.random() * spread;
				parts.push({
					x, y,
					vx: vx() + Math.cos(a) * s,
					vy: vy() + Math.sin(a) * s,
					w: 6 + Math.random() * 6,
					h: 9 + Math.random() * 8,
					r: Math.random() * Math.PI,
					vr: (Math.random() - 0.5) * 0.35,
					c: colors[(Math.random() * colors.length) | 0],
					round: Math.random() < 0.25,
					t: Math.random() * 10,
				});
			}
		};
		// A burst from the box, then two cannons from the bottom corners.
		add(150, W / 2, H * 0.42, () => 0, () => -5, 13);
		setTimeout(() => {
			add(70, 0, H, () => 7 + Math.random() * 9, () => -(13 + Math.random() * 9), 2);
			add(70, W, H, () => -(7 + Math.random() * 9), () => -(13 + Math.random() * 9), 2);
		}, 380);
		const start = performance.now();
		const frame = (now) => {
			ctx.clearRect(0, 0, W, H);
			let alive = 0;
			parts.forEach((p) => {
				p.vy += 0.28;
				p.vx *= 0.985;
				p.vy *= 0.985;
				p.x += p.vx;
				p.y += p.vy;
				p.r += p.vr;
				p.t += 0.15;
				if (p.y > H + 30) return;
				alive++;
				ctx.save();
				ctx.translate(p.x, p.y);
				ctx.rotate(p.r);
				ctx.scale(1, Math.cos(p.t)); // Flutter.
				ctx.fillStyle = p.c;
				if (p.round) {
					ctx.beginPath();
					ctx.arc(0, 0, p.w / 2, 0, Math.PI * 2);
					ctx.fill();
				} else {
					ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
				}
				ctx.restore();
			});
			if ((alive || now - start < 600) && now - start < 7000 && canvas.isConnected) requestAnimationFrame(frame);
			else ctx.clearRect(0, 0, W, H);
		};
		requestAnimationFrame(frame);
	};

	/* The reveal --------------------------------------------------------- */
	let open = false;

	const celebrate = (st) => {
		if (open) return;
		open = true;
		hideCard();
		const back = document.activeElement;

		const pop = el('div', 'gift-pop');
		pop.setAttribute('role', 'dialog');
		pop.setAttribute('aria-modal', 'true');
		pop.setAttribute('aria-labelledby', 'gift-pop-title');

		const canvas = el('canvas', 'gift-pop__confetti');
		canvas.setAttribute('aria-hidden', 'true');

		const box = el('div', 'gift-pop__card');
		const x = el('button', 'gift-pop__x');
		x.type = 'button';
		x.setAttribute('aria-label', 'Zamknij');
		x.innerHTML = X_SVG;
		box.appendChild(x);

		const stage = el('div', 'gift-pop__stage');
		stage.setAttribute('aria-hidden', 'true');
		stage.appendChild(el('span', 'gift-pop__rays'));
		const img = el('img', 'gift-pop__img');
		img.src = st.img;
		img.alt = '';
		stage.appendChild(img);
		const gbox = el('span', 'gift-pop__box');
		gbox.appendChild(el('span', 'gift-pop__base'));
		gbox.appendChild(el('span', 'gift-pop__lid'));
		stage.appendChild(gbox);
		box.appendChild(stage);

		box.appendChild(el('p', 'gift-pop__kicker', 'Prezent odblokowany!'));
		const h = el('h2', 'gift-pop__title', 'Twój prezent-niespodzianka to…');
		h.id = 'gift-pop-title';
		box.appendChild(h);
		const reveal = el('div', 'gift-pop__reveal');
		reveal.appendChild(el('p', 'gift-pop__name', st.name));
		const note = el('p', 'gift-pop__note');
		note.appendChild(el('b', '', 'GRATIS'));
		note.append(' – już czeka w Twoim koszyku.');
		reveal.appendChild(note);
		const row = el('div', 'gift-pop__actions');
		const onCart = cfg.cart && location.href.split(/[?#]/)[0].replace(/\/$/, '') === cfg.cart.replace(/\/$/, '');
		if (cfg.cart && !onCart) {
			const go = el('a', 'gift-pop__btn gift-pop__btn--main', 'Zobacz koszyk');
			go.href = cfg.cart;
			row.appendChild(go);
		}
		const more = el('button', 'gift-pop__btn' + (onCart ? ' gift-pop__btn--main' : ''), onCart ? 'Super!' : 'Kupuj dalej');
		more.type = 'button';
		row.appendChild(more);
		reveal.appendChild(row);
		box.appendChild(reveal);

		pop.appendChild(box);
		pop.appendChild(canvas);
		document.body.appendChild(pop);
		document.documentElement.classList.add('gift-pop-on');

		const close = () => {
			if (!open) return;
			open = false;
			document.removeEventListener('keydown', onKey);
			pop.classList.add('is-leaving');
			document.documentElement.classList.remove('gift-pop-on');
			setTimeout(() => pop.remove(), reduce ? 0 : 300);
			if (back && back.focus) back.focus();
		};
		const onKey = (e) => {
			if (e.key === 'Escape') close();
			if (e.key === 'Tab') { // Keep focus inside the pop-up.
				const f = Array.from(box.querySelectorAll('a[href], button'));
				const i = f.indexOf(document.activeElement);
				if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
				else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
			}
		};
		document.addEventListener('keydown', onKey);
		x.addEventListener('click', close);
		more.addEventListener('click', close);
		pop.addEventListener('click', (e) => { if (e.target === pop) close(); });
		more.focus({ preventScroll: true });

		const burst = () => {
			box.classList.add('is-open');
			if (!reduce) confetti(canvas);
		};
		if (reduce) burst();
		else {
			const t = setTimeout(burst, 1100); // Shake first, then open.
			stage.addEventListener('click', () => { clearTimeout(t); burst(); }, { once: true });
		}
	};

	/* The home tile: no more secret once the gift is in the cart --------- */
	// The page may come from the cache, so the tile is switched here, in the visitor's browser.
	const tile = (st) => {
		const t = document.querySelector('.surprise__tile--gift');
		if (!t) return;
		const parts = {
			kicker: t.querySelector('.surprise__kicker'),
			title: t.querySelector('.surprise__title'),
			meta: t.querySelector('.surprise__meta'),
			cta: t.querySelector('.surprise__cta'),
			img: t.querySelector('.surprise__media img'),
		};
		if (!t.dataset.orig) { // Remember the secret version, to go back if the cart drops below the value.
			t.dataset.orig = JSON.stringify({
				kicker: parts.kicker ? parts.kicker.textContent : '',
				title: parts.title ? parts.title.innerHTML : '', // Our own markup: long text + short phone label.
				meta: parts.meta ? parts.meta.textContent : '',
				cta: parts.cta ? parts.cta.innerHTML : '',
				href: parts.cta ? parts.cta.getAttribute('href') : '',
				src: parts.img ? parts.img.getAttribute('src') : '',
				srcset: parts.img ? parts.img.getAttribute('srcset') || '' : '',
			});
		}
		const o = JSON.parse(t.dataset.orig);
		const on = !!(st && st.done && st.id);
		const set = (n, v) => { if (n) n.textContent = v; };
		t.classList.toggle('is-revealed', on);
		set(parts.kicker, on ? 'Prezent odblokowany!' : o.kicker);
		if (parts.title) { if (on) parts.title.textContent = st.name; else parts.title.innerHTML = o.title; }
		set(parts.meta, on ? 'GRATIS – już czeka w Twoim koszyku.' : o.meta);
		if (parts.cta) {
			if (on) parts.cta.innerHTML = '<span class="surprise__long">Zobacz koszyk</span><span class="surprise__short" aria-hidden="true">Koszyk</span>';
			else parts.cta.innerHTML = o.cta;
			parts.cta.setAttribute('href', on && cfg.cart ? cfg.cart : o.href);
		}
		if (parts.img) {
			if (on && st.img) { parts.img.removeAttribute('srcset'); parts.img.setAttribute('src', st.img); parts.img.alt = st.name; }
			else if (!on) {
				parts.img.setAttribute('src', o.src);
				if (o.srcset) parts.img.setAttribute('srcset', o.srcset);
				parts.img.alt = '';
			}
		}
	};

	/* Tapping the secret gift tile: say how to unlock it ------------------ */
	// Until the gift is in the cart, the tile does not jump to the shop: it first explains the rule.
	let lastSt = null;
	let info = null;

	const closeInfo = () => {
		if (!info) return;
		const n = info;
		info = null;
		n.classList.add('is-leaving');
		document.removeEventListener('keydown', onKey);
		setTimeout(() => n.remove(), reduce ? 0 : 260);
	};
	const onKey = (e) => { if (e.key === 'Escape') closeInfo(); };

	const showInfo = (t, href) => {
		if (info) return;
		const min = t.dataset.giftMin || '';
		const wrap = el('div', 'gift-info');
		wrap.addEventListener('click', (e) => { if (e.target === wrap) closeInfo(); });
		const box = el('div', 'gift-info__box');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-labelledby', 'gift-info-title');

		const x = el('button', 'gift-info__x');
		x.type = 'button';
		x.setAttribute('aria-label', 'Zamknij');
		x.innerHTML = X_SVG;
		x.addEventListener('click', closeInfo);
		box.appendChild(x);

		const icon = el('span', 'gift-info__icon');
		icon.innerHTML = GIFT_SVG;
		icon.appendChild(el('span', 'gift-info__q', '?'));
		box.appendChild(icon);

		const h = el('h2', 'gift-info__title', 'Prezent-niespodzianka czeka!');
		h.id = 'gift-info-title';
		box.appendChild(h);
		const p = el('p', 'gift-info__text');
		p.append('Zrób zakupy za min. ');
		p.appendChild(el('b', '', min));
		p.append(', a prezent odblokuje się sam w Twoim koszyku. Co to będzie? Zobaczysz po odblokowaniu!');
		box.appendChild(p);

		if (lastSt && lastSt.left && !lastSt.done) {
			const left = el('p', 'gift-info__left');
			left.append('Brakuje Ci jeszcze ');
			left.appendChild(el('b', '', lastSt.left));
			box.appendChild(left);
			const bar = el('span', 'gift-prog__bar gift-info__bar');
			const fill = el('span', 'gift-prog__fill');
			fill.style.width = Math.max(4, Math.min(100, lastSt.pct | 0)) + '%';
			bar.appendChild(fill);
			box.appendChild(bar);
		}

		const go = el('a', 'btn btn--primary gift-info__go', 'Zobacz produkty');
		go.href = href;
		box.appendChild(go);

		wrap.appendChild(box);
		document.body.appendChild(wrap);
		info = wrap;
		document.addEventListener('keydown', onKey);
		requestAnimationFrame(() => go.focus({ preventScroll: true }));
	};

	document.addEventListener('click', (e) => {
		const cta = e.target.closest && e.target.closest('.surprise__tile--gift .surprise__cta');
		if (!cta) return;
		const t = cta.closest('.surprise__tile--gift');
		if (t.classList.contains('is-revealed')) return; // Gift in the cart: go to the cart.
		e.preventDefault();
		showInfo(t, cta.getAttribute('href'));
	});

	/* Reading the cart --------------------------------------------------- */
	let lastKey = '';

	const handle = (st) => {
		if (!st) return;
		lastSt = st;
		const key = [st.done, st.id, st.pct, st.text].join('|');
		if (key === lastKey) return;
		lastKey = key;
		tile(st);
		if (st.done && st.id) {
			put(window.sessionStorage, PREV, '100');
			if (get(window.localStorage, SEEN) !== String(st.id)) {
				put(window.localStorage, SEEN, String(st.id));
				celebrate(st);
			}
			return;
		}
		if (!st.text || !st.left) return; // Offer off, or the customer removed the gift.
		put(window.localStorage, SEEN, null); // Below the value again: the next gift is a new surprise.
		const prev = parseInt(get(window.sessionStorage, PREV) || '0', 10) || 0;
		put(window.sessionStorage, PREV, String(st.pct | 0));
		if ((st.pct | 0) > prev) progress(st, prev);
	};

	let timer = 0;
	const check = () => {
		clearTimeout(timer);
		timer = setTimeout(() => {
			if (!hasCart()) {
				lastSt = null;
				put(window.sessionStorage, PREV, null);
				tile(null);
				return;
			}
			const url = cfg.api + (cfg.api.indexOf('?') === -1 ? '?' : '&') + '_=' + Date.now();
			fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
				.then((r) => (r.ok ? r.json() : null))
				.then((cart) => handle(cart && cart.extensions ? cart.extensions.ace_gift : null))
				.catch(() => {});
		}, 350);
	};

	// Block cart and checkout: the cart data is already in the page and changes live.
	const watchBlocks = (tries) => {
		const data = window.wp && window.wp.data;
		const sel = data && data.select && data.select('wc/store/cart');
		if (!sel || !sel.getCartData) {
			if (tries < 20 && document.querySelector('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout')) setTimeout(() => watchBlocks(tries + 1), 250);
			return false;
		}
		const read = () => {
			const c = sel.getCartData();
			if (c && c.extensions && c.extensions.ace_gift) handle(c.extensions.ace_gift);
		};
		read();
		data.subscribe(read);
		return true;
	};

	const start = () => {
		if (document.querySelector('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout')) watchBlocks(0);
		else check();
		if (window.jQuery) {
			window.jQuery(document.body).on('added_to_cart removed_from_cart updated_cart_totals updated_checkout', check);
		}
		document.body.addEventListener('wc-blocks_added_to_cart', check);
		document.body.addEventListener('wc-blocks_removed_from_cart', check);
	};
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
	else start();
})();
