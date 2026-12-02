/* global wp */
(() => {
  const { createElement: el, Fragment } = wp.element;
  const { InspectorControls, useBlockProps } = wp.blockEditor;
  const { PanelBody, SelectControl, TextControl } = wp.components;
  const Preview = wp.serverSideRender.ServerSideRender || wp.serverSideRender;
  const block = 'translateall/language-switcher';
  const layouts = [
    { label: 'Keuzelijst', value: 'dropdown' },
    { label: 'Naast elkaar', value: 'inline' },
    { label: 'Eén wisselknop bij twee talen', value: 'alternate' },
    { label: 'Popup', value: 'popup' },
  ];
  const labels = [
    { label: 'Taalnaam', value: 'name' },
    { label: 'Korte taalcode', value: 'code' },
    { label: 'Taalnaam en code', value: 'both' },
    { label: 'Alleen vlag', value: 'flag' },
  ];
  const controls = [
    { key: 'layout', label: 'Desktop', options: layouts },
    { key: 'mobileLayout', label: 'Mobiel', options: [{ label: 'Zelfde als desktop', value: 'same' }, ...layouts] },
    { key: 'labels', label: 'Taalaanduiding', options: labels },
    { key: 'triggerLabels', label: 'Label op de knop', options: [{ label: 'Zelfde als taalaanduiding', value: 'same' }, ...labels] },
    { key: 'flags', label: 'Vlaggen', options: [
      { label: 'Tonen', value: 'yes' },
      { label: 'Verbergen', value: 'no' },
    ] },
    { key: 'theme', label: 'Stijl', options: [
      { label: 'Licht', value: 'light' },
      { label: 'Donker', value: 'dark' },
      { label: 'Contour', value: 'outline' },
      { label: 'Eigen kleuren', value: 'custom' },
    ] },
  ];

  wp.blocks.registerBlockType(block, {
    edit({ attributes, setAttributes }) {
      const fields = controls.map(({ key, label, options }) => el(SelectControl, {
        key,
        label,
        value: attributes[key] || '',
        options: [{ label: 'Instellingen van de site', value: '' }, ...options],
        onChange(value) { setAttributes({ [key]: value }); },
      }));
      return el(Fragment, null,
        el(InspectorControls, null, el(PanelBody, { title: 'Taalkiezer' }, ...fields,
          el(TextControl, {
            label: 'Eigen knoptekst (optioneel)',
            value: attributes.buttonText || '',
            maxLength: 32,
            onChange(value) { setAttributes({ buttonText: value }); },
          })
        )),
        el('div', useBlockProps(), el('div', { inert: '', 'aria-hidden': true },
          el(Preview, {
            block,
            attributes,
            EmptyResponsePlaceholder: () => el('p', null, 'Kies een extra taal onder TranslateAll → Talen.'),
          })
        ))
      );
    },
    save() { return null; },
  });
})();
