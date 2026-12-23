/**
 * Free gift message above the block cart and checkout. The text comes from the shop (Store API,
 * extensions.ace_gift), so it follows every change in the cart without a page reload.
 */
(() => {
	'use strict';

	let box = null;
	let last = '';

	const place = () => {
		if (box && box.isConnected) return box;
		const host = document.querySelector('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout');
		if (!host) return null;
		box = document.createElement('div');
		box.className = 'gift-note gift-note--block';
		box.setAttribute('role', 'status');
		box.hidden = true;
		host.parentNode.insertBefore(box, host);
		return box;
	};

	const show = (st) => {
		const b = place();
		if (!b) return;
		const key = st ? st.text + '|' + st.pct + '|' + st.done : '';
		if (key === last) return;
		last = key;
		if (!st || !st.text) { b.hidden = true; return; }
		b.classList.toggle('gift-note--done', !!st.done);
		b.textContent = '';
		const p = document.createElement('p');
		p.textContent = st.text;
		b.appendChild(p);
		if (!st.done) {
			const bar = document.createElement('span');
			bar.className = 'gift-note__bar';
			bar.setAttribute('aria-hidden', 'true');
			const fill = document.createElement('span');
			fill.style.width = Math.max(0, Math.min(100, st.pct | 0)) + '%';
			bar.appendChild(fill);
			b.appendChild(bar);
		}
		b.hidden = false;
	};

	const start = (tries) => {
		const data = window.wp && window.wp.data;
		const sel = data && data.select && data.select('wc/store/cart');
		if (!sel || !sel.getCartData) {
			if (tries < 60) setTimeout(() => start(tries + 1), 250);
			return;
		}
		const read = () => {
			const cart = sel.getCartData();
			show(cart && cart.extensions ? cart.extensions.ace_gift : null);
		};
		read();
		data.subscribe(read);
	};
	start(0);
})();
