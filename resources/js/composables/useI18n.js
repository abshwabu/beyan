import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

function getNestedValue(obj, path) {
    if (!obj || typeof path !== 'string') return undefined;
    return path.split('.').reduce((acc, part) => (acc && acc[part] !== undefined ? acc[part] : undefined), obj);
}

export function translateKey(translations, key, fallback = null, params = {}) {
    let value = getNestedValue(translations, key);

    if (typeof value !== 'string') {
        value = fallback !== null ? fallback : key;
    }

    if (params && typeof params === 'object') {
        for (const [paramKey, paramVal] of Object.entries(params)) {
            value = value.replaceAll(`:${paramKey}`, String(paramVal ?? ''));
        }
    }

    return value;
}

export function useI18n() {
    const page = usePage();

    const locale = computed(() => page.props.i18n?.locale || page.props.locale || 'en');
    const direction = computed(() => page.props.i18n?.direction || page.props.direction || (locale.value === 'ar' ? 'rtl' : 'ltr'));
    const isRtl = computed(() => direction.value === 'rtl');
    const translations = computed(() => page.props.i18n?.translations || {});

    const t = (key, fallback = null, params = {}) => {
        return translateKey(translations.value, key, fallback, params);
    };

    return {
        locale,
        direction,
        isRtl,
        translations,
        t,
    };
}
