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
