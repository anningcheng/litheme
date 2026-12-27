/* global LithemeCommerce */
/**
 * Litheme QR login panel behaviour (vanilla JS, no build step).
 *
 * - POST {rest}            -> create a pending QR login token (generic / wechat)
 * - GET  {status-url}      -> poll; the server sets the auth cookie on confirmation
 * - Generic QR is rendered by window.LithemeCommerce.renderQR (storefront module).
 *   When that renderer is not available we never throw: the panel falls back to a
 *   clickable confirmation / password-login link.
 */
(function () {
	'use strict';

	var MODE_COPY = {
		generic: {
			desc: '用手机相机或扫码应用扫描二维码，在已登录本站的手机上确认登录。',
			steps: [ '使用手机扫描二维码', '在已登录本站的手机上确认登录', '当前页面将自动登录并跳转' ],
			waiting: '等待手机确认…'
		},
		wechat: {
			desc: '使用微信扫描二维码并关注公众号，即可自动登录。',
			steps: [ '使用微信扫描二维码', '关注公众号完成身份确认', '当前页面将自动登录并跳转' ],
			waiting: '等待微信确认…'
		}
	};

	function safeHref(value) {
		if (!value || typeof value !== 'string') return '';
		try {
			var url = new URL(value, window.location.href);
			if (url.protocol === 'http:' || url.protocol === 'https:') return url.href;
		} catch (e) {}
		return '';
	}

	function parseResponse(res) {
		return res.text().then(function (text) {
			var data = null;
			try {
				data = text ? JSON.parse(text) : null;
			} catch (e) {
				data = null;
			}
			return { ok: res.ok, status: res.status, data: data && typeof data === 'object' ? data : null };
		});
	}

	function init(root) {
		if (!root || root.getAttribute('data-lt-qr-init') === '1') return;
		root.setAttribute('data-lt-qr-init', '1');

		var genericOn = root.getAttribute('data-generic') === '1';
		var wechatOn = root.getAttribute('data-wechat') === '1';
		var restUrl = root.getAttribute('data-rest') || '/wp-json/litheme/v1/auth/qr';
		var statusUrl = root.getAttribute('data-status-url') || restUrl.replace(/\/+$/, '') + '/status';
		var loginUrl = root.getAttribute('data-login-url') || '';
		var nonce = root.getAttribute('data-nonce') || '';

		var codeEl = root.querySelector('[data-lt-qr-code]');
		var statusEl = root.querySelector('[data-lt-qr-status]');
		var refreshBtn = root.querySelector('[data-lt-qr-refresh]');
		var descEl = root.querySelector('[data-lt-qr-desc]');
		var fallbackEl = root.querySelector('[data-lt-qr-fallback]');
		var stepsEl = root.querySelector('[data-lt-qr-steps]');
		var panelEl = root.querySelector('#lt-qr-panel');
		var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-lt-qr-mode]'));

		var state = {
			mode: genericOn ? 'generic' : (wechatOn ? 'wechat' : ''),
			token: '',
			key: '',
			generation: 0,
			timer: 0,
			deadline: 0,
			busy: false,
			failures: 0
		};

		function el(tag, className, text) {
			var node = document.createElement(tag);
			if (className) node.className = className;
			if (text !== undefined && text !== null) node.textContent = String(text);
			return node;
		}

		function setStatus(text, tone) {
			if (statusEl) {
				statusEl.textContent = text;
				statusEl.classList.toggle('is-error', tone === 'error');
				statusEl.classList.toggle('is-ok', tone === 'ok');
			}
			root.setAttribute('data-lt-qr-state', tone || 'info');
		}

		function setBusy(busy) {
			state.busy = !!busy;
			if (refreshBtn) refreshBtn.disabled = !!busy;
			root.classList.toggle('is-busy', !!busy);
		}

		function setPlaceholder(text) {
			if (!codeEl) return;
			codeEl.innerHTML = '';
			codeEl.appendChild(el('span', 'lt-qr-code-placeholder', text));
		}

		function clearFallback() {
			if (!fallbackEl) return;
			fallbackEl.innerHTML = '';
			fallbackEl.hidden = true;
		}

		function clearPolling() {
			if (state.timer) {
				window.clearTimeout(state.timer);
				state.timer = 0;
			}
		}

		function linksFor(extra) {
			var links = [];
			(extra || []).forEach(function (item) {
				var href = safeHref(item.href);
				if (href) links.push({ href: href, label: item.label });
			});
			var loginHref = safeHref(loginUrl);
			if (loginHref) links.push({ href: loginHref, label: '使用账号密码登录' });
			return links;
		}

		function showFallback(message, links) {
			if (!fallbackEl) return;
			fallbackEl.innerHTML = '';
			if (message) fallbackEl.appendChild(el('p', 'lt-qr-fallback-text', message));
			var list = el('div', 'lt-qr-fallback-links');
			(links || []).forEach(function (item) {
				var link = el('a', 'lt-qr-fallback-link', item.label);
				link.href = item.href;
				list.appendChild(link);
			});
			if (list.childNodes.length) fallbackEl.appendChild(list);
			fallbackEl.hidden = false;
		}

		function showLoginFallback(message) {
			showFallback(message || '请使用账号密码登录。', linksFor([]));
		}

		function fallbackForQR(qr, manualOpen) {
			var extra = manualOpen ? [ { href: qr, label: '在本机打开确认页' } ] : [];
			showFallback(
				manualOpen ? '二维码暂时无法显示，可点击下方链接继续登录。' : '二维码加载失败，请刷新后重试，或使用账号密码登录。',
				linksFor(extra)
			);
		}

		function headers(withJson) {
			var result = { Accept: 'application/json' };
			if (withJson) result['Content-Type'] = 'application/json';
			if (nonce) result['X-WP-Nonce'] = nonce;
			return result;
		}

		function request(url, options) {
			var opts = {
				credentials: 'same-origin',
				cache: 'no-store',
				method: options.method || 'GET',
				headers: options.headers || { Accept: 'application/json' }
			};
			if (options.body !== undefined) opts.body = options.body;
			return window.fetch(url, opts).then(parseResponse);
		}

		function errorText(result, fallback) {
			if (result && result.data && typeof result.data.message === 'string' && result.data.message) return result.data.message;
			if (result && result.status === 429) return '操作过于频繁，请稍后再试。';
			return fallback;
		}

		function getRenderer() {
			var commerce = window.LithemeCommerce;
			return commerce && typeof commerce.renderQR === 'function' ? commerce : null;
		}

		function waitForRenderer(timeout) {
			return new Promise(function (resolve) {
				var renderer = getRenderer();
				if (renderer) {
					resolve(renderer);
					return;
				}
				var started = Date.now();
				(function check() {
					var current = getRenderer();
					if (current) {
						resolve(current);
						return;
					}
					if (Date.now() - started >= timeout) {
						resolve(null);
						return;
					}
					window.setTimeout(check, 80);
				})();
			});
		}

		function fail(message, generation, placeholder) {
			if (generation !== state.generation) return;
			clearPolling();
			state.token = '';
			state.key = '';
			root.classList.remove('is-waiting');
			root.classList.remove('is-confirmed');
			root.classList.add('is-error');
			setStatus(message, 'error');
			setPlaceholder(placeholder || '二维码暂不可用');
			setBusy(false);
			showLoginFallback(message);
		}

		function expire(generation) {
			if (generation !== state.generation) return;
			clearPolling();
			state.token = '';
			state.key = '';
			root.classList.remove('is-waiting');
			root.classList.add('is-expired');
			setStatus('二维码已过期，请点击“刷新二维码”重新获取。', 'error');
			setPlaceholder('二维码已过期');
			setBusy(false);
			showFallback('二维码已过期，请刷新后重试；也可以使用账号密码登录。', linksFor([]));
		}

		function schedulePoll(generation, delay) {
			if (generation !== state.generation) return;
			clearPolling();
			state.timer = window.setTimeout(function () {
				state.timer = 0;
				poll(generation);
			}, delay);
		}

		function poll(generation) {
			if (generation !== state.generation || !state.token || !state.key) return;
			if (Date.now() >= state.deadline) {
				expire(generation);
				return;
			}
			// Poll less often (and skip requests) while the tab is in the background.
			if (document.hidden) {
				schedulePoll(generation, 4000);
				return;
			}
			var separator = statusUrl.indexOf('?') === -1 ? '?' : '&';
			var url = statusUrl + separator + 'token=' + encodeURIComponent(state.token) + '&key=' + encodeURIComponent(state.key);
			request(url, { method: 'GET', headers: { Accept: 'application/json' } })
				.then(function (res) {
					if (generation !== state.generation) return;
					var data = res.data || {};
					if (res.ok && data.status === 'confirmed') {
						clearPolling();
						state.token = '';
						state.key = '';
						root.classList.remove('is-waiting');
						root.classList.add('is-confirmed');
						setStatus('登录成功，正在跳转…', 'ok');
						var target = safeHref(data.redirect || '');
						if (target) window.location.href = target;
						else window.location.reload();
						return;
					}
					if (data.status === 'expired' || res.status === 410) {
						expire(generation);
						return;
					}
					if (data.status === 'invalid' || res.status === 403) {
						fail(data.message || '二维码已失效，请刷新后重试。', generation, '二维码已失效');
						return;
					}
					if (res.status === 429) {
						fail(errorText(res, '操作过于频繁，请稍后再试。'), generation);
						return;
					}
					if (!res.ok) {
						state.failures += 1;
						if (state.failures >= 4) {
							fail(errorText(res, '查询登录状态失败，请刷新后重试。'), generation, '状态查询失败');
							return;
						}
						schedulePoll(generation, 2500);
						return;
					}
					// pending (or any unknown non-error state): keep waiting.
					state.failures = 0;
					schedulePoll(generation, 1800);
				})
				.catch(function () {
					if (generation !== state.generation) return;
					state.failures += 1;
					if (state.failures >= 5) {
						fail('网络异常，暂时无法确认登录状态，请刷新后重试。', generation, '网络异常');
						return;
					}
					schedulePoll(generation, 2600);
				});
		}

		function startPolling(generation) {
			if (generation !== state.generation || !state.token || !state.key) return;
			state.failures = 0;
			root.classList.remove('is-error');
			root.classList.remove('is-expired');
			root.classList.add('is-waiting');
			root.setAttribute('data-lt-qr-state', 'waiting');
			schedulePoll(generation, 1500);
		}

		function renderQr(data, generation) {
			if (generation !== state.generation || !codeEl) return;
			var qr = typeof data.qr === 'string' ? data.qr : '';
			codeEl.innerHTML = '';
			if (state.mode === 'wechat' || data.image === true) {
				var img = document.createElement('img');
				img.className = 'lt-qr-image';
				img.width = 220;
				img.height = 220;
				img.alt = '微信公众号登录二维码';
				img.src = qr;
				img.addEventListener('error', function () {
					if (generation !== state.generation) return;
					clearPolling();
					state.token = '';
					state.key = '';
					root.classList.remove('is-waiting');
					root.classList.add('is-error');
					setStatus('微信二维码图片加载失败，请刷新后重试或使用账号密码登录。', 'error');
					setPlaceholder('二维码加载失败');
					setBusy(false);
					fallbackForQR(qr, false);
				});
				codeEl.appendChild(img);
				setStatus(MODE_COPY[state.mode].waiting);
				startPolling(generation);
				return;
			}

			// Generic QR: the storefront module renders the SVG asynchronously after load.
			setStatus('正在加载二维码组件…');
			waitForRenderer(1800).then(function (renderer) {
				if (generation !== state.generation) return;
				if (!renderer) {
					root.classList.add('is-error');
					setStatus('二维码组件未加载，请点击下方链接继续登录。', 'error');
					setPlaceholder('二维码组件未加载');
					setBusy(false);
					fallbackForQR(qr, true);
					return;
				}
				try {
					codeEl.innerHTML = '';
					var result = renderer.renderQR(codeEl, qr);
					if (result && typeof result.then === 'function') {
						result.then(function () {
							if (generation !== state.generation) return;
							// The storefront renderer resolves even when it fails internally (it reports via data attribute/text).
							if (!codeEl.querySelector('svg, img, canvas')) {
								clearPolling();
								state.token = '';
								state.key = '';
								root.classList.remove('is-waiting');
								root.classList.add('is-error');
								setStatus('二维码渲染失败，请点击下方链接继续登录。', 'error');
								setPlaceholder('二维码加载失败');
								setBusy(false);
								fallbackForQR(qr, true);
							}
						}).catch(function () {
							if (generation !== state.generation) return;
							clearPolling();
							state.token = '';
							state.key = '';
							root.classList.remove('is-waiting');
							root.classList.add('is-error');
							setStatus('二维码渲染失败，请点击下方链接继续登录。', 'error');
							setPlaceholder('二维码加载失败');
							setBusy(false);
							fallbackForQR(qr, true);
						});
					}
					setStatus(MODE_COPY[state.mode].waiting);
					startPolling(generation);
				} catch (e) {
					clearPolling();
					state.token = '';
					state.key = '';
					root.classList.remove('is-waiting');
					root.classList.add('is-error');
					setStatus('二维码渲染失败，请点击下方链接继续登录。', 'error');
					setPlaceholder('二维码加载失败');
					setBusy(false);
					fallbackForQR(qr, true);
				}
			});
		}

		function start() {
			if (!state.mode) {
				setStatus('扫码登录暂未开启，请使用账号密码登录。', 'error');
				setPlaceholder('扫码登录未开启');
				showLoginFallback('扫码登录暂未开启，请使用账号密码登录。');
				return;
			}
			state.generation += 1;
			var generation = state.generation;
			clearPolling();
			state.token = '';
			state.key = '';
			state.failures = 0;
			root.classList.remove('is-error', 'is-expired', 'is-waiting', 'is-confirmed');
			root.removeAttribute('data-lt-qr-state');
			clearFallback();
			setBusy(true);
			setStatus('正在生成二维码…');
			setPlaceholder('正在生成二维码…');

			request(restUrl, {
				method: 'POST',
				headers: headers(true),
				body: JSON.stringify({ mode: state.mode })
			})
				.then(function (res) {
					if (generation !== state.generation) return;
					var data = res.data || {};
					if (!res.ok || !data.token || !data.key || !data.qr) {
						fail(errorText(res, '生成二维码失败，请稍后重试。'), generation, '生成二维码失败');
						return;
					}
					state.token = String(data.token);
					state.key = String(data.key);
					state.deadline = Date.now() + Math.max(30, parseInt(data.expires, 10) || 300) * 1000;
					setBusy(false);
					renderQr(data, generation);
				})
				.catch(function () {
					if (generation !== state.generation) return;
					fail('网络异常，无法生成二维码，请检查网络后重试。', generation, '网络异常');
				});
		}

		function setMode(mode) {
			if (mode !== 'generic' && mode !== 'wechat') return;
			if (mode === 'generic' && !genericOn) return;
			if (mode === 'wechat' && !wechatOn) return;
			state.mode = mode;
			tabs.forEach(function (tab) {
				var active = tab.getAttribute('data-lt-qr-mode') === mode;
				tab.classList.toggle('is-active', active);
				tab.setAttribute('aria-selected', active ? 'true' : 'false');
				if (active && panelEl && tab.id) panelEl.setAttribute('aria-labelledby', tab.id);
			});
			var copy = MODE_COPY[mode];
			if (descEl && copy) descEl.textContent = copy.desc;
			if (stepsEl && copy) {
				var items = stepsEl.querySelectorAll('li');
				copy.steps.forEach(function (text, index) {
					if (items[index]) items[index].textContent = text;
				});
			}
			start();
		}

		if (!window.fetch || !window.Promise) {
			setStatus('当前浏览器不支持扫码登录，请使用账号密码登录。', 'error');
			if (codeEl) setPlaceholder('请使用账号密码登录');
			showLoginFallback('当前浏览器不支持扫码登录，请使用账号密码登录。');
			return;
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				var mode = tab.getAttribute('data-lt-qr-mode');
				if (mode && mode !== state.mode) setMode(mode);
			});
		});
		if (refreshBtn) {
			refreshBtn.addEventListener('click', function () {
				if (state.busy) return;
				start();
			});
		}
		document.addEventListener('visibilitychange', function () {
			if (document.hidden || state.busy || !state.token || !state.key) return;
			clearPolling();
			state.timer = window.setTimeout(function () {
				state.timer = 0;
				poll(state.generation);
			}, 120);
		});

		// Reflect the initial mode copy for the active tab, then request a QR.
		var initialCopy = MODE_COPY[state.mode];
		if (descEl && initialCopy) descEl.textContent = initialCopy.desc;
		if (stepsEl && initialCopy) {
			var initialItems = stepsEl.querySelectorAll('li');
			initialCopy.steps.forEach(function (text, index) {
				if (initialItems[index]) initialItems[index].textContent = text;
			});
		}
		start();
	}

	function boot() {
		var root = document.getElementById('lt-qr-login');
		if (root) init(root);
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
