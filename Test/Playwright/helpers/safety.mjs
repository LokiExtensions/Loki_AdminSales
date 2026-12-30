export function assertDisposableEnvironment(environment, baseURL) {
    if (environment.LOKI_ADMIN_SALES_DISPOSABLE !== '1') {
        throw new Error('Sales tests require explicit disposable installation opt-in');
    }
    if (environment.MAGENTO_ROOT !== '/tmp/magento') {
        throw new Error('Sales tests require the disposable Magento root');
    }
    if (!environment.LOKI_ADMIN_SALES_BASE_URL || !baseURL
        || new URL(baseURL).href !== new URL(environment.LOKI_ADMIN_SALES_BASE_URL).href) {
        throw new Error('Browser URL must match the explicitly opted-in disposable URL');
    }
}

export function bookmarkDeleteQuery(namespace, adminId) {
    const namespaces = ['sales_order_grid', 'sales_order_invoice_grid', 'sales_order_shipment_grid', 'sales_order_creditmemo_grid'];
    if (!namespaces.includes(namespace) || !Number.isSafeInteger(adminId) || adminId < 1) {
        throw new Error('Bookmark cleanup requires a sales namespace and an exact administrator ID');
    }
    return `DELETE FROM ui_bookmark WHERE namespace = '${namespace}' AND user_id = ${adminId}`;
}
