/**
 * TopsyTap footer preset accordion, mobile only (0.0.52).
 *
 * Ready made footer presets mark link and contact columns with
 * the topsytap-footer-accordion class and their heading widget with
 * topsytap-footer-accordion-title. On desktop and tablet nothing here
 * runs: every column stays open and the headings are plain
 * headings. At 767px and below each marked column becomes an
 * accordion: the heading turns into a press-to-open button and
 * the widgets under it fold into a panel, collapsed by default.
 * Resizing back above the breakpoint restores the original
 * Elementor markup untouched. Without JavaScript the columns
 * simply stay open, so no content is ever trapped.
 *
 * Custom footers without preset classes work too: when no
 * marked column exists, any footer column (Elementor, block
 * editor or plain headings) that starts with a heading and has
 * content under it becomes a one-tap accordion column. This is
 * controlled by the Mobile accordion toggle on the Footer
 * screen, for every live footer, template or custom made.
 *
 * Only one column stays open at a time: opening a column folds
 * the others, and if the opened panel would run past the bottom
 * of the screen the page glides just enough that every link in
 * it is visible without a second manual scroll. This behaviour
 * was first shipped as a live-site fix on globaltransport.info
 * on 2026-12-16 and ported back into the plugin source the same
 * day so a plugin update cannot overwrite it.
 */
(function () {
	'use strict';

	var mq = window.matchMedia('(max-width: 767px)');
	var built = [];
	var uid = 0;

	function reducedMotion() {
		return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	}

	function buildColumn(column, presetHeading, presetWrap) {
		if (column.getAttribute('data-topsytap-accordion-built') === '1') return;
		var wrap = presetWrap || column.querySelector(':scope > .elementor-widget-wrap') || column;
		var heading = presetHeading || wrap.querySelector(':scope > .topsytap-footer-accordion-title');
		if (!heading) return;
		// A heading with nothing under it never becomes a toggle.
		if (!heading.nextElementSibling) return;

		var titleEl = heading.querySelector('.elementor-heading-title') || heading;
		var title = (titleEl.textContent || '').trim();
		if (!title) return;

		uid++;
		var panelId = 'topsytap-footer-panel-' + uid;
		var buttonId = 'topsytap-footer-toggle-' + uid;

		var panel = document.createElement('div');
		panel.className = 'topsytap-footer-accordion-panel';
		panel.id = panelId;
		panel.setAttribute('role', 'region');
		panel.setAttribute('aria-labelledby', buttonId);
		panel.hidden = true;

		var inner = document.createElement('div');
		inner.className = 'topsytap-footer-accordion-panel-inner';
		panel.appendChild(inner);

		// Everything after the heading widget folds into the panel.
		var node = heading.nextElementSibling;
		while (node) {
			var next = node.nextElementSibling;
			inner.appendChild(node);
			node = next;
		}
		wrap.appendChild(panel);

		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'topsytap-footer-accordion-toggle';
		button.id = buttonId;
		button.setAttribute('aria-expanded', 'false');
		button.setAttribute('aria-controls', panelId);

		// Keep the owner's heading design on the mobile toggle:
		// color, font and casing come from the heading itself.
		var headingStyle = window.getComputedStyle(titleEl);
		button.style.color = headingStyle.color;
		button.style.fontFamily = headingStyle.fontFamily;
		button.style.fontSize = headingStyle.fontSize;
		button.style.fontWeight = headingStyle.fontWeight;
		button.style.textTransform = headingStyle.textTransform;
		button.style.letterSpacing = headingStyle.letterSpacing;

		var label = document.createElement('span');
		label.textContent = title;
		var chevron = document.createElement('span');
		chevron.className = 'topsytap-footer-accordion-chevron';
		chevron.setAttribute('aria-hidden', 'true');
		button.appendChild(label);
		button.appendChild(chevron);

		if (heading.classList.contains('elementor-align-center')) {
			column.classList.add('topsytap-footer-accordion--center');
		}
		heading.classList.add('topsytap-footer-accordion-heading-hidden');
		wrap.insertBefore(button, heading);

		button.addEventListener('click', function () {
			toggle(button, panel);
		});

		column.setAttribute('data-topsytap-accordion-built', '1');
		built.push({ column: column, wrap: wrap, heading: heading, button: button, panel: panel, inner: inner });
	}

	function closeItem(item) {
		if (item.button.getAttribute('aria-expanded') !== 'true') return;
		item.button.setAttribute('aria-expanded', 'false');
		if (reducedMotion()) {
			item.panel.hidden = true;
			item.panel.style.height = '';
			return;
		}
		item.panel.style.height = item.panel.scrollHeight + 'px';
		// Force reflow so the height transition runs.
		void item.panel.offsetHeight;
		item.panel.style.height = '0px';
		window.setTimeout(function () {
			if (item.button.getAttribute('aria-expanded') === 'false') {
				item.panel.hidden = true;
				item.panel.style.height = '';
			}
		}, 380);
	}

	// If the opened panel runs past the bottom of the screen,
	// glide the page just enough that the toggle and every link
	// in the panel sit inside one screen.
	function glideIntoView(item) {
		var rect = item.panel.getBoundingClientRect();
		var toggleRect = item.button.getBoundingClientRect();
		var overflow = rect.bottom - (window.innerHeight - 16);
		if (overflow <= 0 && toggleRect.top >= 0) return;
		// Never glide so far that the toggle itself leaves the top.
		var delta = Math.min(overflow, Math.max(toggleRect.top - 16, 0));
		if (delta <= 0) return;
		if (reducedMotion()) {
			window.scrollBy(0, delta);
			return;
		}
		var startY = window.pageYOffset;
		var start = null;
		function step(now) {
			if (start === null) start = now;
			var t = Math.min((now - start) / 420, 1);
			// cubic-bezier(.22, 1, .36, 1) approximation, easeOutQuint.
			var eased = 1 - Math.pow(1 - t, 5);
			window.scrollTo(0, startY + delta * eased);
			if (t < 1) window.requestAnimationFrame(step);
		}
		window.requestAnimationFrame(step);
	}

	function toggle(button, panel) {
		var item = null;
		built.forEach(function (candidate) {
			if (candidate.button === button) item = candidate;
		});
		if (!item) return;
		if (button.getAttribute('aria-expanded') === 'true') {
			closeItem(item);
			return;
		}
		// Exclusive accordion: opening one column folds the rest.
		built.forEach(function (other) {
			if (other !== item) closeItem(other);
		});
		button.setAttribute('aria-expanded', 'true');
		if (reducedMotion()) {
			panel.hidden = false;
			panel.style.height = '';
			glideIntoView(item);
			return;
		}
		panel.hidden = false;
		panel.style.height = '0px';
		void panel.offsetHeight;
		panel.style.height = panel.scrollHeight + 'px';
		window.setTimeout(function () {
			if (button.getAttribute('aria-expanded') === 'true') {
				panel.style.height = '';
				glideIntoView(item);
			}
		}, 380);
	}

	function destroyAll() {
		built.forEach(function (item) {
			// Move the folded widgets back out, in order, then
			// remove the panel and button and unhide the heading.
			while (item.inner.firstChild) {
				item.wrap.insertBefore(item.inner.firstChild, item.panel);
			}
			item.panel.remove();
			item.button.remove();
			item.heading.classList.remove('topsytap-footer-accordion-heading-hidden');
			item.column.classList.remove('topsytap-footer-accordion--center');
			item.column.removeAttribute('data-topsytap-accordion-built');
			if (item.column.classList.contains('topsytap-footer-accordion--plain')) {
				while (item.column.firstChild) {
					item.column.parentNode.insertBefore(item.column.firstChild, item.column);
				}
				item.column.remove();
			}
		});
		built = [];
	}

	function buildGeneric(footer) {
		// Elementor and block editor columns: first heading wins.
		footer.querySelectorAll('.elementor-column, .wp-block-column').forEach(function (column) {
			if (column.querySelector('.elementor-column, .wp-block-column')) return;
			var wrap = column.querySelector(':scope > .elementor-widget-wrap') || column;
			var heading = null;
			Array.prototype.forEach.call(wrap.children, function (child) {
				if (heading) return;
				if (child.matches('h2, h3, h4, h5, h6') || child.querySelector(':scope .elementor-heading-title')) heading = child;
			});
			if (heading) buildColumn(column, heading, wrap);
		});
		if (built.length) return;
		// Plain footer: each heading plus what follows it, up to
		// the next heading, becomes one accordion section.
		var root = footer.querySelector('.topsytap-footer-text-content') || footer;
		var headings = root.querySelectorAll(':scope h2, :scope h3, :scope h4');
		headings.forEach(function (heading) {
			if (!heading.nextElementSibling) return;
			var section = document.createElement('div');
			section.className = 'topsytap-footer-accordion topsytap-footer-accordion--plain';
			heading.parentNode.insertBefore(section, heading);
			section.appendChild(heading);
			var node = section.nextElementSibling;
			while (node && !node.matches('h2, h3, h4')) {
				var next = node.nextElementSibling;
				section.appendChild(node);
				node = next;
			}
			buildColumn(section, heading, section);
		});
	}

	function sync() {
		if (mq.matches) {
			var footer = document.querySelector('.topsytap-site-footer.topsytap-mobile-accordion-on');
			if (!footer) return;
			var marked = footer.querySelectorAll('.topsytap-footer-accordion');
			if (marked.length) {
				marked.forEach(function (column) { buildColumn(column); });
			} else {
				buildGeneric(footer);
			}
		} else if (built.length) {
			destroyAll();
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', sync);
	} else {
		sync();
	}
	if (mq.addEventListener) {
		mq.addEventListener('change', sync);
	} else if (mq.addListener) {
		mq.addListener(sync);
	}

	window.TopsyTapFooterAccordion = { refresh: sync };
})();
