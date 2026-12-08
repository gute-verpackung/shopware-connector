import template from './gv-connector-status.html.twig';

/**
 * Knoepfe und Stand auf der Konfigurationsseite. Gerechnet wird mit der
 * gespeicherten Konfiguration - darum vorher speichern.
 */
export default {
    template,

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            ping: null,
            status: null,
            lastResult: null,
            busy: null,
        };
    },

    created() {
        this.loadStatus();
    },

    methods: {
        call(method, path, body = {}) {
            const client = Shopware.Service('syncService').httpClient;
            const headers = Shopware.Service('syncService').getBasicHeaders();

            return method === 'get'
                ? client.get(path, { headers })
                : client.post(path, body, { headers });
        },

        loadStatus() {
            return this.call('get', '/_action/gv-connector/status').then((response) => {
                this.status = response.data;
            });
        },

        run(action, body = {}) {
            this.busy = action;

            return this.call('post', `/_action/gv-connector/${action}`, body)
                .then((response) => {
                    if (action === 'test') {
                        this.ping = response.data;
                    } else {
                        this.lastResult = response.data;
                    }

                    return this.loadStatus();
                })
                .catch((error) => {
                    this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail ?? String(error) });
                })
                .finally(() => {
                    this.busy = null;
                });
        },

        pretty(value) {
            return JSON.stringify(value, null, 2);
        },

        stateVariant(state) {
            if (state === 'failed') {
                return 'critical';
            }

            return state === 'ok' ? 'positive' : 'attention';
        },
    },
};
