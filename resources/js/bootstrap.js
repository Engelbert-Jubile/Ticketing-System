import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.axios.defaults.baseURL = '/';

// Axios reads the current XSRF-TOKEN cookie for each same-origin request.
// A fixed meta token becomes stale when the session token rotates.
let redirectingToLogin = false;
axios.interceptors.response.use(undefined, error => {
    const { status, data } = error.response ?? {};
    if (!redirectingToLogin && status === 401 && data?.code === 'session_expired'
        && typeof data.login_url === 'string' && data.login_url.startsWith('/') && !data.login_url.startsWith('//')) {
        const loginUrl = new URL(data.login_url, window.location.origin);
        if (loginUrl.origin === window.location.origin) {
            redirectingToLogin = true;
            window.location.assign(loginUrl.href);
        }
    }

    return Promise.reject(error);
});
