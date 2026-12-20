(() => {
    const name = 'stapleport_collect';
    const settings = window.wc.wcSettings.getSetting(name + '_data', {});
    if (!settings.title) return;
    const element = window.wp.element.createElement;
    const content = element('p', null, settings.description);
    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name,
        label: element('span', null, settings.title),
        ariaLabel: settings.title,
        content,
        edit: content,
        canMakePayment: () => true,
        supports: { features: settings.supports },
    });
})();
