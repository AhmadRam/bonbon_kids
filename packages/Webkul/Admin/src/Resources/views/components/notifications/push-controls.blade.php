@props([
    'compact' => false,
    'renderTag' => true,
])

@if ($renderTag)
    <v-push-notification-controls :compact="{{ $compact ? 'true' : 'false' }}"></v-push-notification-controls>
@endif

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-push-notification-controls-template"
    >
        <div
            :class="compact
                ? 'border-b bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950'
                : 'box-shadow mb-4 rounded-md bg-white p-4 dark:bg-gray-900'"
            @click.stop
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span
                        class="inline-block h-2.5 w-2.5 rounded-full"
                        :class="isSubscribed ? 'bg-green-500' : 'bg-gray-400'"
                    ></span>

                    <div>
                        <p class="text-xs font-semibold text-gray-800 dark:text-white sm:text-sm">
                            @lang('admin::app.notifications.push.title')
                        </p>

                        <p
                            v-if="! compact"
                            class="text-xs text-gray-600 dark:text-gray-300"
                        >
                            @lang('admin::app.notifications.push.description')
                        </p>
                    </div>
                </div>

                <span
                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                    :class="isSubscribed
                        ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'
                        : 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-300'"
                >
                    @{{ isSubscribed ? labels.enabled : labels.disabled }}
                </span>
            </div>

            <!-- Action Buttons -->
            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-all disabled:cursor-not-allowed disabled:opacity-50"
                    :class="isSubscribed
                        ? 'border border-red-300 bg-white text-red-600 hover:bg-red-50 dark:border-red-800 dark:bg-gray-900 dark:text-red-400 dark:hover:bg-red-950/30'
                        : 'bg-blue-600 text-white hover:bg-blue-700'"
                    :disabled="isBusy || ! canToggle"
                    @click.stop="toggleSubscription"
                >
                    <template v-if="isBusy">
                        @lang('admin::app.notifications.push.processing')
                    </template>
                    <template v-else>
                        @{{ isSubscribed ? labels.disableBtn : labels.enableBtn }}
                    </template>
                </button>

                <button
                    type="button"
                    class="rounded-md border border-blue-600 bg-white px-3 py-1.5 text-xs font-semibold text-blue-600 transition-all hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-gray-900 dark:text-blue-400 dark:hover:bg-gray-800"
                    :disabled="isTesting || ! isSubscribed || ! isConfigured"
                    @click.stop="sendTestNotification"
                >
                    @{{ isTesting ? labels.sending : labels.testBtn }}
                </button>
            </div>

            <!-- Warning States -->
            <p
                v-if="! isConfigured && ! isLoadingStatus"
                class="mt-2 text-xs text-amber-600 dark:text-amber-400"
            >
                @lang('admin::app.notifications.push.not-configured')
            </p>

            <p
                v-else-if="permissionState === 'denied'"
                class="mt-2 text-xs text-red-600 dark:text-red-400"
            >
                @lang('admin::app.notifications.push.permission-denied')
            </p>

            <p
                v-else-if="! isSupported && ! iosNeedsInstall"
                class="mt-2 text-xs text-amber-600 dark:text-amber-400"
            >
                @lang('admin::app.notifications.push.not-supported')
            </p>

            <!-- iOS 16.4+ Add to Home Screen Guidance -->
            <div
                v-if="iosNeedsInstall"
                class="mt-2.5 rounded-md border border-amber-200 bg-amber-50 p-2.5 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <p class="font-semibold">
                    @lang('admin::app.notifications.push.ios-guide-title')
                </p>

                <p class="mt-1 leading-5">
                    @lang('admin::app.notifications.push.ios-guide-description')
                </p>
            </div>

            <details
                v-else
                class="mt-2 text-xs text-gray-600 dark:text-gray-300"
            >
                <summary class="cursor-pointer font-medium text-blue-600 hover:underline dark:text-blue-400">
                    @lang('admin::app.notifications.push.ios-guide-title')
                </summary>

                <p class="mt-1 leading-5 text-gray-600 dark:text-gray-300">
                    @lang('admin::app.notifications.push.ios-guide-description')
                </p>
            </details>
        </div>
    </script>

    <script type="module">
        app.component('v-push-notification-controls', {
            template: '#v-push-notification-controls-template',

            props: {
                compact: {
                    type: Boolean,
                    default: false,
                },
            },

            data() {
                return {
                    isLoadingStatus: true,
                    isConfigured: false,
                    vapidPublicKey: '',
                    isSupported: false,
                    isIos: false,
                    isStandalone: false,
                    permissionState: 'default',
                    isSubscribed: false,
                    isBusy: false,
                    isTesting: false,
                    labels: {
                        enabled: "@lang('admin::app.notifications.push.enabled')",
                        disabled: "@lang('admin::app.notifications.push.disabled')",
                        enableBtn: "@lang('admin::app.notifications.push.enable-btn')",
                        disableBtn: "@lang('admin::app.notifications.push.disable-btn')",
                        testBtn: "@lang('admin::app.notifications.push.test-btn')",
                        sending: "@lang('admin::app.notifications.push.sending')",
                        subscribeFailed: "@lang('admin::app.notifications.push.subscribe-failed')",
                        unsubscribeFailed: "@lang('admin::app.notifications.push.unsubscribe-failed')",
                        permissionDenied: "@lang('admin::app.notifications.push.permission-denied')",
                        testFailed: "@lang('admin::app.notifications.push.test-failed')",
                    },
                };
            },

            computed: {
                iosNeedsInstall() {
                    return this.isIos && ! this.isStandalone;
                },

                canToggle() {
                    if (this.isSubscribed) {
                        return true;
                    }

                    return this.isConfigured
                        && this.isSupported
                        && ! this.iosNeedsInstall
                        && this.permissionState !== 'denied';
                },
            },

            mounted() {
                this.refreshState();

                this.$emitter.on('push-subscription-updated', this.handleExternalSync);
            },

            beforeUnmount() {
                this.$emitter.off('push-subscription-updated', this.handleExternalSync);
            },

            methods: {
                handleExternalSync(payload) {
                    if (payload && typeof payload.subscribed === 'boolean') {
                        this.isSubscribed = payload.subscribed;
                    }

                    if (typeof Notification !== 'undefined') {
                        this.permissionState = Notification.permission;
                    }
                },

                async refreshState() {
                    this.isLoadingStatus = true;

                    const helper = this.$webPush || window.adminWebPush;

                    if (helper) {
                        this.isSupported = helper.isPushSupported();
                        this.isIos = helper.isIosDevice();
                        this.isStandalone = helper.isStandaloneMode();
                    }

                    if (typeof Notification !== 'undefined') {
                        this.permissionState = Notification.permission;
                    }

                    try {
                        const response = await this.$axios.get("{{ route('admin.push_subscriptions.status') }}");

                        this.isConfigured = Boolean(response.data.configured);
                        this.vapidPublicKey = response.data.vapid_public_key || '';

                        if (helper && this.isSupported) {
                            const existingSubscription = await helper.getCurrentSubscription();

                            this.isSubscribed = Boolean(existingSubscription) && Boolean(response.data.subscribed);
                        } else {
                            this.isSubscribed = false;
                        }
                    } catch (error) {
                        this.isConfigured = false;
                    } finally {
                        this.isLoadingStatus = false;
                    }
                },

                async toggleSubscription() {
                    if (this.isBusy) {
                        return;
                    }

                    if (this.isSubscribed) {
                        await this.disablePush();
                    } else {
                        await this.enablePush();
                    }
                },

                async enablePush() {
                    const helper = this.$webPush || window.adminWebPush;

                    if (! helper || ! this.vapidPublicKey) {
                        return;
                    }

                    this.isBusy = true;

                    try {
                        const subscriptionData = await helper.subscribeDevice(this.vapidPublicKey);

                        const response = await this.$axios.post(
                            "{{ route('admin.push_subscriptions.store') }}",
                            subscriptionData
                        );

                        this.isSubscribed = true;
                        this.permissionState = typeof Notification !== 'undefined' ? Notification.permission : 'granted';
                        this.$emitter.emit('push-subscription-updated', { subscribed: true });
                        this.$emitter.emit('add-flash', {
                            type: 'success',
                            message: response.data.message,
                        });
                    } catch (error) {
                        if (typeof Notification !== 'undefined') {
                            this.permissionState = Notification.permission;
                        }

                        const message = error?.message === 'denied'
                            ? this.labels.permissionDenied
                            : (error?.response?.data?.message || this.labels.subscribeFailed);

                        this.$emitter.emit('add-flash', {
                            type: 'error',
                            message,
                        });
                    } finally {
                        this.isBusy = false;
                    }
                },

                async disablePush() {
                    const helper = this.$webPush || window.adminWebPush;

                    if (! helper) {
                        return;
                    }

                    this.isBusy = true;

                    try {
                        const endpoint = await helper.unsubscribeDevice();

                        if (endpoint) {
                            const response = await this.$axios.delete(
                                "{{ route('admin.push_subscriptions.destroy') }}",
                                { data: { endpoint } }
                            );

                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });
                        }

                        this.isSubscribed = false;
                        this.$emitter.emit('push-subscription-updated', { subscribed: false });
                    } catch (error) {
                        this.$emitter.emit('add-flash', {
                            type: 'error',
                            message: error?.response?.data?.message || this.labels.unsubscribeFailed,
                        });
                    } finally {
                        this.isBusy = false;
                    }
                },

                async sendTestNotification() {
                    if (this.isTesting || ! this.isSubscribed) {
                        return;
                    }

                    this.isTesting = true;

                    try {
                        const response = await this.$axios.post("{{ route('admin.push_subscriptions.test') }}");

                        this.$emitter.emit('add-flash', {
                            type: 'success',
                            message: response.data.message,
                        });
                    } catch (error) {
                        this.$emitter.emit('add-flash', {
                            type: 'error',
                            message: error?.response?.data?.message || this.labels.testFailed,
                        });
                    } finally {
                        this.isTesting = false;
                    }
                },
            },
        });
    </script>
@endPushOnce
