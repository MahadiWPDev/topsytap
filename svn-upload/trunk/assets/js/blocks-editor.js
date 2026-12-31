(function (blocks, element, serverSideRender, i18n) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;
	function preview(name) {
		return function () {
			return el('div', { className: 'topsytap-block-preview' },
				el(serverSideRender, { block: name }));
		};
	}
	blocks.registerBlockType('topsytap/header', {
		edit: preview('topsytap/header'),
		save: function () { return null; }
	});
	blocks.registerBlockType('topsytap/footer', {
		edit: preview('topsytap/footer'),
		save: function () { return null; }
	});
})(window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n);
