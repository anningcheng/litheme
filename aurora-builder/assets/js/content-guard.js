/**
 * Litheme content guard: copy protection for paid-copy articles + "copy full text" action.
 * Plain JS, no dependencies. Messages are provided through LithemeContentGuard (wp_localize_script).
 */
(function () {
	'use strict';

	var config = (typeof window !== 'undefined' && window.LithemeContentGuard) ? window.LithemeContentGuard : {};
	var messages = {
		copyOk: config.copyOk || '已复制全文。',
		copyFail: config.copyFail || '复制失败，请手动选择文本后复制。',
		copyEmpty: config.copyEmpty || '没有可复制的内容。',
		lockedCopy: config.lockedCopy || '本文已开启复制保护，购买复制权限后可复制全文。',
		lockedAction: config.lockedAction || '本文内容受保护，暂不支持复制或右键菜单。',
		copiedLabel: config.copiedLabel || '已复制'
	};

	var toastTimer = null;

	function elementOf(target) {
		if (!target) {
			return null;
		}
		if (target.nodeType === 3) {
			return target.parentElement;
		}
		return target.nodeType === 1 ? target : null;
	}

	function showToast(message) {
		if (!message || !document.body) {
			return;
		}
		var toast = document.querySelector('.lt-copy-toast');
		if (!toast) {
			toast = document.createElement('div');
			toast.className = 'lt-copy-toast';
			toast.setAttribute('role', 'status');
			toast.setAttribute('aria-live', 'polite');
			document.body.appendChild(toast);
		}
		toast.textContent = message;
		toast.classList.add('is-visible');
		if (toastTimer) {
			window.clearTimeout(toastTimer);
		}
		toastTimer = window.setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 2600);
	}

	function isEditable(target) {
		var node = elementOf(target);
		if (!node || typeof node.closest !== 'function') {
			return false;
		}
		return !!node.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]');
	}

	function lockedRoot(target) {
		var node = elementOf(target);
		if (!node || typeof node.closest !== 'function') {
			return null;
		}
		return node.closest('.lt-copy-locked, [data-lt-copy-guard="1"]');
	}

	function selectionTouchesLocked() {
		var selection = window.getSelection ? window.getSelection() : null;
		if (!selection || selection.isCollapsed || !selection.rangeCount) {
			return false;
		}
		var anchor = elementOf(selection.anchorNode);
		if (anchor && lockedRoot(anchor) && !isEditable(anchor)) {
			return true;
		}
		var focus = elementOf(selection.focusNode);
		return !!(focus && lockedRoot(focus) && !isEditable(focus));
	}

	function blockEvent(event) {
		var node = elementOf(event.target);
		if (!node) {
			return;
		}
		var isCopy = event.type === 'copy' || event.type === 'cut';
		if (isCopy && selectionTouchesLocked()) {
			event.preventDefault();
			event.stopPropagation();
			showToast(messages.lockedCopy);
			return;
		}
		var root = lockedRoot(node);
		if (!root || isEditable(node)) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		if (isCopy) {
			showToast(messages.lockedCopy);
		} else if (event.type === 'contextmenu') {
			showToast(messages.lockedAction);
		}
	}

	['copy', 'cut', 'contextmenu', 'selectstart', 'dragstart'].forEach(function (type) {
		document.addEventListener(type, blockEvent, true);
	});

	function fallbackCopy(text) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', 'readonly');
		area.style.position = 'fixed';
		area.style.top = '-1000px';
		area.style.left = '-1000px';
		area.style.opacity = '0';
		document.body.appendChild(area);
		var copied = false;
		try {
			area.focus();
			area.select();
			area.setSelectionRange(0, text.length);
			copied = document.execCommand('copy');
		} catch (error) {
			copied = false;
		}
		if (area.parentNode) {
			area.parentNode.removeChild(area);
		}
		return copied;
	}

	function copyText(text) {
		if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function'
			&& (window.isSecureContext || location.protocol === 'https:')) {
			return navigator.clipboard.writeText(text).then(function () {
				return true;
			}).catch(function () {
				return fallbackCopy(text);
			});
		}
		return Promise.resolve(fallbackCopy(text));
	}

	function feedback(button, message) {
		var bar = button.closest ? button.closest('.lt-copy-bar') : null;
		var status = bar ? bar.querySelector('.lt-copy-feedback') : null;
		if (status) {
			status.textContent = message || '';
		}
	}

	document.addEventListener('click', function (event) {
		var node = elementOf(event.target);
		var button = node && node.closest ? node.closest('[data-lt-copy-content]') : null;
		if (!button) {
			return;
		}
		event.preventDefault();

		var selector = button.getAttribute('data-lt-copy-content') || '';
		var target = null;
		if (selector.charAt(0) === '#') {
			target = document.getElementById(selector.slice(1));
		}
		if (!target) {
			showToast(messages.copyFail);
			feedback(button, messages.copyFail);
			return;
		}
		if (lockedRoot(target)) {
			showToast(messages.lockedCopy);
			feedback(button, messages.lockedCopy);
			return;
		}

		var text = (target.innerText || target.textContent || '').replace(/\s+$/, '');
		text = text.replace(/^\s+/, '');
		if (!text) {
			showToast(messages.copyEmpty);
			feedback(button, messages.copyEmpty);
			return;
		}

		var original = button.getAttribute('data-lt-label') || button.textContent;
		button.setAttribute('data-lt-label', original);
		button.disabled = true;

		copyText(text).then(function (copied) {
			button.disabled = false;
			if (copied) {
				button.textContent = messages.copiedLabel;
				showToast(messages.copyOk);
				feedback(button, messages.copyOk);
				window.setTimeout(function () {
					button.textContent = original;
					feedback(button, '');
				}, 2000);
			} else {
				button.textContent = original;
				showToast(messages.copyFail);
				feedback(button, messages.copyFail);
			}
		});
	});
})();
