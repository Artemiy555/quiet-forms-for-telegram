/* Quiet Forms for Telegram: sending the forms and the floating "Message us" button. No dependencies. */
(function () {
	'use strict';

	var T = window.QFT || {};
	var FAIL = T.fail || 'Could not send. Please try again a bit later.';

	// Works for every form with class qft-form: contact (data-endpoint="lead") and review (data-endpoint="review").
	function setup(form) {
		var api = form.getAttribute('data-api');
		var endpoint = form.getAttribute('data-endpoint') || 'lead';
		var locale = form.getAttribute('data-locale') || '';
		var button = form.querySelector('.qft-form__submit');
		var status = form.querySelector('.qft-form__status');
		var tokenPromise = null;

		// The token is requested only when a person starts filling in the form.
		function token(fresh) {
			if (!tokenPromise || fresh) {
				tokenPromise = fetch(api + 'token?locale=' + encodeURIComponent(locale), { credentials: 'omit', cache: 'no-store' })
					.then(function (r) { return r.json(); })
					.then(function (j) {
						if (!j || !j.token) throw new Error((j && j.message) || FAIL);
						return j.token;
					});
				tokenPromise.catch(function () { tokenPromise = null; });
			}
			return tokenPromise;
		}

		form.addEventListener('focusin', function () { token(false); }, { once: true });

		function show(text, kind) {
			status.textContent = text;
			status.className = 'qft-form__status' + (kind ? ' is-' + kind : '');
		}

		function fieldError(input, text) {
			input.setAttribute('aria-invalid', 'true');
			input.focus();
			show(text, 'error');
		}

		function values(tok) {
			var data = { token: tok, page: location.pathname, locale: locale };
			Array.prototype.forEach.call(form.elements, function (el) {
				if (!el.name) return;
				data[el.name] = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value;
			});
			return data;
		}

		function send(tok, retries) {
			return fetch(api + endpoint, {
				method: 'POST',
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify(values(tok))
			}).then(function (r) {
				return r.json().catch(function () { return {}; }).then(function (j) {
					// Sent too quickly after the form was opened: wait and try once more.
					if (j.code === 'wait' && retries > 0) {
						return new Promise(function (res) { setTimeout(res, 3200); }).then(function () { return send(tok, retries - 1); });
					}
					if (j.code === 'token' && retries > 0) {
						return token(true).then(function (t) { return send(t, retries - 1); });
					}
					return j;
				});
			});
		}

		// Checks in the browser; the server repeats all of them.
		function invalid() {
			var els = form.querySelectorAll('[required]');
			for (var i = 0; i < els.length; i++) {
				var el = els[i];
				var msg = el.getAttribute('data-msg') || T.required || 'Please fill in this field.';
				if (el.type === 'checkbox' ? !el.checked : el.value.trim().length < (+el.getAttribute('minlength') || 1)) {
					return [el, msg];
				}
				if (el.name === 'phone') {
					var digits = el.value.replace(/\D+/g, '');
					if (digits.length < 7 || digits.length > 15) return [el, msg];
				}
			}
			return null;
		}

		function clearMark(e) {
			if (e.target.hasAttribute('aria-invalid')) e.target.removeAttribute('aria-invalid');
		}
		form.addEventListener('input', clearMark);
		form.addEventListener('change', clearMark);

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (button.disabled) return;
			var bad = invalid();
			if (bad) return fieldError(bad[0], bad[1]);

			button.disabled = true;
			show(T.sending || '…', '');
			token(false)
				.then(function (t) { return send(t, 2); })
				.then(function (j) {
					if (j && j.ok) {
						form.reset();
						show(j.message, 'ok');
						tokenPromise = null;
					} else if (j && j.code && form.elements[j.code]) {
						fieldError(form.elements[j.code], j.message);
					} else {
						show((j && j.message) || FAIL, 'error');
					}
				})
				.catch(function (err) { show((err && err.message) || FAIL, 'error'); })
				.then(function () { button.disabled = false; });
		});
	}

	document.querySelectorAll('form.qft-form').forEach(setup);

	/* Floating button: opens a short form, closes on ×, Esc or a click outside. */
	var fab = document.querySelector('[data-qft-fab]');
	if (!fab) return;
	var open = fab.querySelector('.qft-fab__button');
	var panel = fab.querySelector('.qft-fab__panel');
	var close = fab.querySelector('.qft-fab__close');

	function toggle(show) {
		panel.hidden = !show;
		fab.classList.toggle('is-open', show);
		open.setAttribute('aria-expanded', show ? 'true' : 'false');
		// On touch screens the keyboard would cover the panel right away, so no automatic focus there.
		if (show && !window.matchMedia('(hover: none)').matches) {
			var first = panel.querySelector('input:not([type=hidden]):not([tabindex="-1"])');
			if (first) first.focus({ preventScroll: true });
		}
	}

	function hide() {
		toggle(false);
		open.focus({ preventScroll: true });
	}

	open.addEventListener('click', function () { toggle(panel.hidden); });
	close.addEventListener('click', hide);
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !panel.hidden) hide();
	});
	document.addEventListener('click', function (e) {
		if (!panel.hidden && !fab.contains(e.target)) toggle(false);
	});
})();
