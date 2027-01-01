/* global wp */
(function () {
	'use strict';
	const el = wp.element.createElement;
	const { Fragment, useState, memo } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, CheckboxControl, ToggleControl, Placeholder, Button } = wp.components;
	const { __, _x } = wp.i18n;
	const ServerSideRender = wp.serverSideRender.default || wp.serverSideRender;
	// Native SSR owns content. Avoid re-rendering it for editor-only styling changes:
	// older core versions can cancel a pending debounced request on an unrelated render.
	const ContentPreview = memo(ServerSideRender, (a, b) => a.block === b.block &&
		JSON.stringify(a.attributes) === JSON.stringify(b.attributes));
	const metrics = [
		['name', __('Project name', 'bigfoot-project-stats')],
		['downloaded', __('Total downloads', 'bigfoot-project-stats')],
		['active_installs', __('Active installations', 'bigfoot-project-stats')],
		['version', __('Version', 'bigfoot-project-stats')],
		['last_updated', __('Last updated', 'bigfoot-project-stats')],
		['added', __('Available since', 'bigfoot-project-stats')],
		['rating', __('Average rating', 'bigfoot-project-stats')],
		['num_ratings', __('Number of ratings', 'bigfoot-project-stats')],
		['requires', __('Requires WordPress', 'bigfoot-project-stats')],
		['tested', __('Tested up to', 'bigfoot-project-stats')],
		['requires_php', __('Requires PHP', 'bigfoot-project-stats')]
	];
	const validSlug = (slug) => typeof slug === 'string' && slug.length <= 100 && /^[a-z0-9]+(?:-[a-z0-9]+)*$/i.test(slug.trim());
	const definitions = [
		['card', _x('Bigfoot Project Stats: Status Card', 'block title', 'bigfoot-project-stats'), _x('Show selected statistics for a WordPress.org project.', 'block description', 'bigfoot-project-stats'), [_x('project status card', 'block keyword', 'bigfoot-project-stats'), _x('plugin', 'block keyword', 'bigfoot-project-stats'), _x('theme', 'block keyword', 'bigfoot-project-stats')]],
		['metric', _x('Bigfoot Project Stats: Metric Tile', 'block title', 'bigfoot-project-stats'), _x('Show one statistic for a WordPress.org project.', 'block description', 'bigfoot-project-stats'), [_x('metric tile', 'block keyword', 'bigfoot-project-stats'), _x('plugin', 'block keyword', 'bigfoot-project-stats'), _x('theme', 'block keyword', 'bigfoot-project-stats')]]
	];
	definitions.forEach(([kind, title, description, keywords]) => {
		const name = 'bigfoot-project-stats/' + kind;
		if (wp.blocks.getBlockType(name)) return;
		const isCard = kind === 'card';
		wp.blocks.registerBlockType(name, {
			title, description, keywords, category: 'widgets', icon: isCard ? 'chart-bar' : 'chart-line',
			edit: function Edit({ attributes, setAttributes }) {
				const appearance = ['outline', 'soft'].includes(attributes.appearance) ? attributes.appearance : 'plain';
				const columns = [2, 3].includes(attributes.columns) ? attributes.columns : 1;
				const classes = 'ibfbps-preview-wrap ' + (isCard ? 'ibfbps-card' : 'ibfbps-tile') +
					(appearance !== 'plain' ? ' ibfbps-appearance-' + appearance : '') +
					(isCard && columns > 1 ? ' ibfbps-columns-' + columns : '');
				const props = useBlockProps({ className: classes });
				const [draft, setDraft] = useState(attributes.slug || '');
				const fields = Array.isArray(attributes.fields) ? attributes.fields : [];
				const settings = el(InspectorControls, {},
					el(PanelBody, { title: __('Project settings', 'bigfoot-project-stats') },
						el(SelectControl, {
							label: __('Project type', 'bigfoot-project-stats'), value: attributes.type || '',
							options: [
								{ label: __('Select a type', 'bigfoot-project-stats'), value: '' },
								{ label: __('Plugin', 'bigfoot-project-stats'), value: 'plugin' },
								{ label: __('Theme', 'bigfoot-project-stats'), value: 'theme' }
							],
							onChange: (type) => setAttributes({ type })
						}),
						el(TextControl, { label: __('WordPress.org slug', 'bigfoot-project-stats'), value: draft, onChange: setDraft, help: __('Enter only the project slug, not a URL.', 'bigfoot-project-stats') }),
						el(Button, { variant: 'secondary', disabled: !validSlug(draft), onClick: () => setAttributes({ slug: draft.trim().toLowerCase() }) }, __('Apply slug', 'bigfoot-project-stats')),
						isCard ? el(Fragment, {}, el('p', {}, __('Card fields', 'bigfoot-project-stats')), ...metrics.map(([value, label]) => el(CheckboxControl, {
							key: value, label, checked: fields.includes(value),
							onChange: (checked) => setAttributes({ fields: checked ? metrics.map(([key]) => key).filter(key => key === value || fields.includes(key)) : fields.filter(key => key !== value) })
						}))) : el(SelectControl, {
							label: __('Metric', 'bigfoot-project-stats'), value: attributes.metric || '',
							options: [{ label: __('Select a metric', 'bigfoot-project-stats'), value: '' }, ...metrics.map(([value, label]) => ({ value, label }))],
							onChange: (metric) => setAttributes({ metric })
						}),
						el(SelectControl, {
							label: __('Appearance', 'bigfoot-project-stats'), value: appearance,
							options: [
								{ value: 'plain', label: __('Plain', 'bigfoot-project-stats') },
								{ value: 'outline', label: __('Outline', 'bigfoot-project-stats') },
								{ value: 'soft', label: __('Soft background', 'bigfoot-project-stats') }
							],
							onChange: (appearance) => setAttributes({ appearance })
						}),
						isCard ? el(SelectControl, {
							label: __('Columns', 'bigfoot-project-stats'), value: String(columns),
							options: [
								{ value: '1', label: __('One column', 'bigfoot-project-stats') },
								{ value: '2', label: __('Up to two columns', 'bigfoot-project-stats') },
								{ value: '3', label: __('Up to three columns', 'bigfoot-project-stats') }
							],
							onChange: (value) => setAttributes({ columns: Number(value) })
						}) : el(ToggleControl, {
							label: __('Show metric icon', 'bigfoot-project-stats'), checked: attributes.show_icon === true,
							onChange: (show_icon) => setAttributes({ show_icon })
						}),
						el(ToggleControl, { label: __('Show source and retrieval time', 'bigfoot-project-stats'), checked: attributes.show_meta !== false, onChange: (show_meta) => setAttributes({ show_meta }) })
					)
				);
				const ready = ['plugin', 'theme'].includes(attributes.type) && validSlug(attributes.slug) && (isCard ? fields.length > 0 : metrics.some(([key]) => key === attributes.metric));
				// ServerSideRender debounces attribute changes. Strip design props from the preview
				// request so native block supports style the editor wrapper, not two nested wrappers.
				const previewAttributes = { type: attributes.type, slug: attributes.slug, show_meta: attributes.show_meta };
				// CSS-only appearance and columns belong to the outer editor wrapper.
				// They need no server request or second preset frame.
				if (isCard) previewAttributes.fields = fields;
				else Object.assign(previewAttributes, { metric: attributes.metric, show_icon: attributes.show_icon === true });
				const preview = ready ? el(ContentPreview, { block: name, attributes: previewAttributes, httpMethod: 'POST', urlQueryArgs: { _locale: 'user' } })
					: el(Placeholder, { label: title, instructions: __('Choose a project and metric in the block settings.', 'bigfoot-project-stats') });
				return el(Fragment, {}, settings, el('div', props, preview));
			},
			save: () => null
		});
	});
}());
