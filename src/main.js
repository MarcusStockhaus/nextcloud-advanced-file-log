import { createApp } from 'vue'
import { translate as t, translatePlural as n, loadTranslations } from '@nextcloud/l10n'
import App from './App.vue'
import router from './router.js'

// Load translations for the current language before mounting the app.
// loadTranslations() fetches /apps/advanced_file_log/l10n/{lang}.json internally.
// Falls through silently if the language is 'en' (default) or on network error.
loadTranslations('advanced_file_log').catch(() => {}).finally(() => {
	const app = createApp(App)
	app.config.globalProperties.t = t
	app.config.globalProperties.n = n
	app.use(router)
	app.mount('#advanced-file-log-app')
})
