import axios from 'axios';

function catalogGet(url, params = {}) {
    return axios.get(url, {
        params,
        paramsSerializer: {
            serialize(p) {
                const search = new URLSearchParams();
                Object.entries(p).forEach(([key, value]) => {
                    if (Array.isArray(value)) {
                        value.forEach((item) => search.append(`${key}[]`, item));
                    } else if (value !== undefined && value !== null && value !== '') {
                        search.append(key, String(value));
                    }
                });
                return search.toString();
            },
        },
    }).then((res) => res.data);
}

export function getSettings() {
    return axios.get('/api/settings').then((res) => ({ ...res.data, logo_url: res.data?.logo_url || '' }));
}

export function getCategories() {
    return catalogGet('/api/categories');
}

export function getBrands() {
    return catalogGet('/api/brands');
}

export function getProducts(params = {}) {
    return catalogGet('/api/products', params);
}

export function getProduct(id) {
    return catalogGet(`/api/products/${id}`);
}
