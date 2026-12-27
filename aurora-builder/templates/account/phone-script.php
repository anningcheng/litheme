<?php
/**
 * Progressive enhancement for phone-code forms. Without JavaScript the send
 * button still submits the form and the server re-renders the page with the
 * test code (when available) inside the feedback area, never in the URL.
 */
defined( 'ABSPATH' ) || exit;
?>
<script>
(function () {
	var forms = document.querySelectorAll('form[data-lt-phone-form]');
	Array.prototype.forEach.call(forms, function (form) {
		if (form.getAttribute('data-lt-phone-ready') === '1') return;
		form.setAttribute('data-lt-phone-ready', '1');
		var button = form.querySelector('[data-lt-send-code]');
		if (!button) return;
		var phone = form.querySelector('input[name="phone"]');
		var status = form.querySelector('[data-lt-code-status]');
		var nonce = form.querySelector('input[name="_lt_nonce"]');
		var label = button.textContent;
		var timer = null;
		var left = 0;
		function say(text, error) {
			if (!status) return;
			status.textContent = text;
			status.classList.toggle('is-error', !!error);
			status.setAttribute('role', error ? 'alert' : 'status');
		}
		function tick() {
			if (left > 0) {
				button.disabled = true;
				button.textContent = '重新获取（' + left + 's）';
				left--;
			} else {
				button.disabled = false;
				button.textContent = label;
				if (timer) {
					clearInterval(timer);
					timer = null;
				}
			}
		}
		function start() {
			if (timer) clearInterval(timer);
			left = 60;
			tick();
			timer = setInterval(tick, 1000);
		}
		button.addEventListener('click', function (event) {
			if (!window.fetch || !window.FormData || !nonce) return;
			event.preventDefault();
			if (button.disabled) return;
			var value = phone ? phone.value.trim() : '';
			if (!value) {
				say('请先输入手机号。', true);
				if (phone) phone.focus();
				return;
			}
			var data = new FormData();
			data.set('_lt_nonce', nonce.value);
			data.set('lt_action', button.value || 'send_code');
			data.set('phone', value);
			button.disabled = true;
			fetch(form.action, {
				method: 'POST',
				mode: 'same-origin',
				cache: 'no-store',
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
				body: data
			})
				.then(function (response) {
					return response.json()
						.then(function (json) { return { ok: response.ok, json: json }; })
						.catch(function () { return { ok: false, json: null }; });
				})
				.then(function (result) {
					if (result.ok && result.json && result.json.success) {
						var payload = result.json.data || {};
						var info = payload.phone_code || payload;
						var message = info.message || '验证码已发送，请注意查收。';
						if (info.debug_code) message += ' 测试验证码：' + info.debug_code;
						say(message, false);
						start();
						return;
					}
					var error = result.json && typeof result.json.data === 'string' ? result.json.data : '发送失败，请稍后重试。';
					say(error, true);
					button.disabled = false;
				})
				.catch(function () {
					say('网络异常，请稍后重试。', true);
					button.disabled = false;
				});
		});
	});
})();
</script>
