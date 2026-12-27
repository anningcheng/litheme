/**
 * Litheme commerce blocks (editor only, no build step).
 *
 * Registers:
 *  - litheme/paid-content   (InnerBlocks, purchasable)
 *  - litheme/paid-download  (server rendered)
 *  - litheme/hidden-download (server rendered, access gated)
 *  - litheme/paid-copy-info (server rendered copy notice / purchase bar)
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n && wp.i18n.__ ? wp.i18n.__ : function (text) { return text; };

	var registerBlockType = wp.blocks.registerBlockType;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var InspectorControls = blockEditor.InspectorControls;
	var InnerBlocks = blockEditor.InnerBlocks;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var TextareaControl = components.TextareaControl;
	var SelectControl = components.SelectControl;
	var Notice = components.Notice;

	var styles = {
		card: {
			display: 'flex',
			flexDirection: 'column',
			gap: '6px',
			margin: '14px 0',
			padding: '14px 16px',
			border: '1px dashed #9db4cf',
			borderRadius: '10px',
			background: '#f5f8fc',
			color: '#1e293b',
			lineHeight: 1.6
		},
		badge: {
			display: 'inline-flex',
			alignItems: 'center',
			gap: '6px',
			width: 'fit-content',
			padding: '2px 10px',
			borderRadius: '999px',
			background: '#e0edff',
			color: '#2563eb',
			fontSize: '12px',
			fontWeight: 600
		},
		title: {
			fontSize: '15px',
			fontWeight: 600,
			color: '#0f172a',
			overflowWrap: 'anywhere'
		},
		meta: {
			margin: 0,
			fontSize: '12px',
			color: '#475569',
			overflowWrap: 'anywhere'
		},
		hint: {
			margin: 0,
			fontSize: '12px',
			color: '#64748b',
			overflowWrap: 'anywhere'
		},
		key: {
			margin: 0,
			fontSize: '11px',
			color: '#64748b',
			wordBreak: 'break-all'
		}
	};

	function randomKey(prefix) {
		var bytes = new Uint8Array(8);
		var i;
		if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
			window.crypto.getRandomValues(bytes);
		} else {
			for (i = 0; i < bytes.length; i++) {
				bytes[i] = Math.floor(Math.random() * 256);
			}
		}
		var out = '';
		for (i = 0; i < bytes.length; i++) {
			out += ('0' + bytes[i].toString(16)).slice(-2);
		}
		return (prefix || 'b') + out;
	}

	/** Generate a stable key once for new blocks; it is stored in the block comment. */
	function useAutoKey(attributes, setAttributes, prefix) {
		useEffect(function () {
			if (!attributes.key) {
				setAttributes({ key: randomKey(prefix) });
			}
		}, [attributes.key]);
	}

	function validPrice(value) {
		var raw = String(value === null || typeof value === 'undefined' ? '' : value).trim();
		if (!/^\d{1,9}(\.\d{1,2})?$/.test(raw)) {
			return false;
		}
		return parseFloat(raw) > 0;
	}

	function priceText(value) {
		return validPrice(value) ? '¥' + String(value).trim() : '尚未设置有效价格';
	}

	function hasFile(attributes) {
		var file = String(attributes.file || '').trim();
		var attachment = parseInt(attributes.attachment_id, 10);
		return file !== '' || (!isNaN(attachment) && attachment > 0);
	}

	function toInt(value) {
		var parsed = parseInt(value, 10);
		return isNaN(parsed) || parsed < 0 ? 0 : parsed;
	}

	function PreviewCard(props) {
		return el(
			'div',
			{ style: styles.card },
			el('span', { style: styles.badge }, props.badge),
			el('strong', { style: styles.title }, props.title),
			props.meta ? el('p', { style: styles.meta }, props.meta) : null,
			props.hint ? el('p', { style: styles.hint }, props.hint) : null
		);
	}

	/* ------------------------------------------------------------------
	 * Paid content (InnerBlocks)
	 * ---------------------------------------------------------------- */
	registerBlockType('litheme/paid-content', {
		apiVersion: 2,
		title: __('付费内容', 'litheme'),
		description: __('用 InnerBlocks 包裹仅购买后可查看的内容；未购买访客只会看到标题、试读文案和购买按钮。', 'litheme'),
		category: 'widgets',
		icon: 'lock',
		keywords: ['paid', 'paywall', '付费', '隐藏内容'],
		attributes: {
			key: { type: 'string', default: '' },
			title: { type: 'string', default: '' },
			price: { type: 'string', default: '' },
			teaser: { type: 'string', default: '' }
		},
		supports: { html: false, customClassName: false },
		edit: function (props) {
			var attrs = props.attributes;
			useAutoKey(attrs, props.setAttributes, 'b');
			var blockProps = useBlockProps({ className: 'lt-paid-content-block' });
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('付费内容设置', 'litheme'), initialOpen: true },
						el(TextControl, {
							label: __('标题', 'litheme'),
							value: attrs.title || '',
							onChange: function (value) { props.setAttributes({ title: value }); },
							help: __('显示在付费墙上的标题，留空时显示“付费内容”。', 'litheme')
						}),
						el(TextControl, {
							label: __('价格（元）', 'litheme'),
							value: attrs.price || '',
							onChange: function (value) { props.setAttributes({ price: value }); },
							help: __('仅用于展示；实际应付金额由服务端按区块设置校验。', 'litheme'),
							inputMode: 'decimal'
						}),
						el(TextareaControl, {
							label: __('试读 / 引导文案', 'litheme'),
							value: attrs.teaser || '',
							onChange: function (value) { props.setAttributes({ teaser: value }); },
							help: __('未购买用户只能看到这段文案（支持简单 HTML），不会看到下方区块内容。', 'litheme')
						}),
						!validPrice(attrs.price)
							? el(Notice, { status: 'warning', isDismissible: false }, __('请填写大于 0 的价格（元，最多两位小数），否则读者无法购买。', 'litheme'))
							: null,
						attrs.key ? el('p', { style: styles.key }, '内容标识：' + attrs.key) : null
					)
				),
				el(
					'div',
					blockProps,
					el(PreviewCard, {
						badge: '🔒 付费内容',
						title: attrs.title || '付费内容',
						meta: '解锁价格：' + priceText(attrs.price),
						hint: '下方区块仅购买后的读者可见；未购买访客只能看到试读文案与购买按钮。'
					}),
					el(InnerBlocks, {
						template: [['core/paragraph', { placeholder: '输入仅付费读者可见的内容…' }]]
					})
				)
			);
		},
		save: function () {
			return el(InnerBlocks.Content);
		}
	});

	/* ------------------------------------------------------------------
	 * Paid download (server rendered)
	 * ---------------------------------------------------------------- */
	registerBlockType('litheme/paid-download', {
		apiVersion: 2,
		title: __('付费下载', 'litheme'),
		description: __('付费后可下载文件；未购买访客只看到价格与购买按钮，不会输出真实文件地址。', 'litheme'),
		category: 'widgets',
		icon: 'download',
		keywords: ['download', 'paid', '付费下载', '附件'],
		attributes: {
			key: { type: 'string', default: '' },
			title: { type: 'string', default: '' },
			file: { type: 'string', default: '' },
			attachment_id: { type: 'number', default: 0 },
			price: { type: 'string', default: '' },
			note: { type: 'string', default: '' }
		},
		supports: { html: false },
		edit: function (props) {
			var attrs = props.attributes;
			useAutoKey(attrs, props.setAttributes, 'd');
			var blockProps = useBlockProps({ className: 'lt-paid-download-block' });
			var missingFile = !hasFile(attrs);
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('付费下载设置', 'litheme'), initialOpen: true },
						el(TextControl, {
							label: __('标题', 'litheme'),
							value: attrs.title || '',
							placeholder: '付费下载',
							onChange: function (value) { props.setAttributes({ title: value }); }
						}),
						el(TextControl, {
							label: __('价格（元）', 'litheme'),
							value: attrs.price || '',
							placeholder: '例如 9.90',
							onChange: function (value) { props.setAttributes({ price: value }); },
							help: __('必须大于 0；实际应付金额由服务端校验。', 'litheme'),
							inputMode: 'decimal'
						}),
						el(TextControl, {
							label: __('文件地址（URL）', 'litheme'),
							value: attrs.file || '',
							placeholder: 'https://example.com/file.zip',
							onChange: function (value) { props.setAttributes({ file: value }); },
							help: __('仅支持 http/https。填写了有效的附件 ID 时优先使用附件地址。', 'litheme'),
							type: 'url'
						}),
						el(TextControl, {
							label: __('附件 ID', 'litheme'),
							value: attrs.attachment_id ? String(attrs.attachment_id) : '',
							onChange: function (value) { props.setAttributes({ attachment_id: toInt(value) }); },
							help: __('可选：媒体库附件 ID；与文件地址二选一。', 'litheme'),
							type: 'number',
							min: 0
						}),
						el(TextareaControl, {
							label: __('说明', 'litheme'),
							value: attrs.note || '',
							onChange: function (value) { props.setAttributes({ note: value }); },
							help: __('显示在下载卡片中的补充说明。', 'litheme')
						}),
						missingFile
							? el(Notice, { status: 'warning', isDismissible: false }, __('请填写有效的文件地址或附件 ID。', 'litheme'))
							: null,
						!validPrice(attrs.price)
							? el(Notice, { status: 'warning', isDismissible: false }, __('请填写大于 0 的价格（元，最多两位小数）。', 'litheme'))
							: null,
						attrs.key ? el('p', { style: styles.key }, '下载项标识：' + attrs.key) : null
					)
				),
				el(
					'div',
					blockProps,
					el(PreviewCard, {
						badge: '⬇ 付费下载',
						title: attrs.title || '付费下载',
						meta: '解锁价格：' + priceText(attrs.price) + ' · ' + (missingFile ? '未配置文件' : '文件已配置'),
						hint: '前台由服务端渲染：已购买用户与管理员看到下载按钮，未购买访客只看到价格与购买按钮。'
					})
				)
			);
		},
		save: function () {
			return null;
		}
	});

	/* ------------------------------------------------------------------
	 * Hidden download (server rendered)
	 * ---------------------------------------------------------------- */
	registerBlockType('litheme/hidden-download', {
		apiVersion: 2,
		title: __('隐藏下载', 'litheme'),
		description: __('按登录、评论或用户组条件显示下载按钮；未满足条件时不会输出真实文件地址。', 'litheme'),
		category: 'widgets',
		icon: 'download',
		keywords: ['download', 'hidden', '隐藏下载', '会员下载', '评论下载'],
		attributes: {
			title: { type: 'string', default: '' },
			file: { type: 'string', default: '' },
			attachment_id: { type: 'number', default: 0 },
			access: { type: 'string', default: 'all' },
			group_id: { type: 'number', default: 0 },
			button_label: { type: 'string', default: '' }
		},
		supports: { html: false },
		edit: function (props) {
			var attrs = props.attributes;
			var access = attrs.access || 'all';
			var blockProps = useBlockProps({ className: 'lt-hidden-download-block' });
			var missingFile = !hasFile(attrs);
			var labels = {
				all: '所有人',
				login: '已登录用户',
				comment: '已评论用户',
				group: '指定用户组（含会员组）'
			};
			var groupId = toInt(attrs.group_id);
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('隐藏下载设置', 'litheme'), initialOpen: true },
						el(TextControl, {
							label: __('标题', 'litheme'),
							value: attrs.title || '',
							placeholder: '资源下载',
							onChange: function (value) { props.setAttributes({ title: value }); }
						}),
						el(SelectControl, {
							label: __('访问条件', 'litheme'),
							value: access,
							options: [
								{ label: '所有人', value: 'all' },
								{ label: '已登录用户', value: 'login' },
								{ label: '已评论用户', value: 'comment' },
								{ label: '指定用户组（含会员组）', value: 'group' }
							],
							onChange: function (value) { props.setAttributes({ access: value }); },
							help: __('未满足条件时只显示提示卡片，不输出文件地址。', 'litheme')
						}),
						access === 'group'
							? el(TextControl, {
								label: __('用户组 ID', 'litheme'),
								value: attrs.group_id ? String(attrs.group_id) : '',
								onChange: function (value) { props.setAttributes({ group_id: toInt(value) }); },
								help: __('在「商城运营 → 用户分组」中查看用户组 ID；有效会员组同样生效。', 'litheme'),
								type: 'number',
								min: 0
							})
							: null,
						el(TextControl, {
							label: __('按钮文字', 'litheme'),
							value: attrs.button_label || '',
							placeholder: '下载文件',
							onChange: function (value) { props.setAttributes({ button_label: value }); }
						}),
						el(TextControl, {
							label: __('文件地址（URL）', 'litheme'),
							value: attrs.file || '',
							placeholder: 'https://example.com/file.zip',
							onChange: function (value) { props.setAttributes({ file: value }); },
							help: __('仅支持 http/https。填写了有效的附件 ID 时优先使用附件地址。', 'litheme'),
							type: 'url'
						}),
						el(TextControl, {
							label: __('附件 ID', 'litheme'),
							value: attrs.attachment_id ? String(attrs.attachment_id) : '',
							onChange: function (value) { props.setAttributes({ attachment_id: toInt(value) }); },
							help: __('可选：媒体库附件 ID；与文件地址二选一。', 'litheme'),
							type: 'number',
							min: 0
						}),
						missingFile
							? el(Notice, { status: 'warning', isDismissible: false }, __('请填写有效的文件地址或附件 ID。', 'litheme'))
							: null,
						access === 'group' && groupId < 1
							? el(Notice, { status: 'warning', isDismissible: false }, __('请填写大于 0 的用户组 ID，否则无人可以下载。', 'litheme'))
							: null
					)
				),
				el(
					'div',
					blockProps,
					el(PreviewCard, {
						badge: '🔐 隐藏下载',
						title: attrs.title || '资源下载',
						meta: '访问条件：' + (labels[access] || '所有人') + (access === 'group' && groupId > 0 ? '（#' + groupId + '）' : '') + ' · ' + (missingFile ? '未配置文件' : '文件已配置'),
						hint: '未满足条件时不输出真实下载地址；管理员与文章作者可预览下载。'
					})
				)
			);
		},
		save: function () {
			return null;
		}
	});

	/* ------------------------------------------------------------------
	 * Paid copy info (server rendered, optional helper)
	 * ---------------------------------------------------------------- */
	registerBlockType('litheme/paid-copy-info', {
		apiVersion: 2,
		title: __('付费复制提示', 'litheme'),
		description: __('在文章中插入复制权限提示与购买入口（需在文章「付费与下载」中开启付费复制）。', 'litheme'),
		category: 'widgets',
		icon: 'clipboard',
		keywords: ['copy', '付费复制', '版权'],
		attributes: {
			text: { type: 'string', default: '' }
		},
		supports: { html: false },
		edit: function (props) {
			var attrs = props.attributes;
			var blockProps = useBlockProps({ className: 'lt-paid-copy-info-block' });
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('付费复制提示设置', 'litheme'), initialOpen: true },
						el(TextareaControl, {
							label: __('自定义提示文案', 'litheme'),
							value: attrs.text || '',
							onChange: function (value) { props.setAttributes({ text: value }); },
							help: __('留空使用默认文案。开启付费复制后，前台会按复制权限显示购买按钮或“复制全文”按钮。', 'litheme')
						})
					)
				),
				el(
					'div',
					blockProps,
					el(PreviewCard, {
						badge: '📋 付费复制提示',
						title: '复制权限提示条',
						meta: attrs.text || '本文受版权保护，购买复制权限后可复制全文内容。',
						hint: '此区块由服务端渲染；仅在文章开启“付费复制”后显示。'
					})
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
