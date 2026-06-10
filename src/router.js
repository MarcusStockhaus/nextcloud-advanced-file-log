import { createRouter, createWebHashHistory } from 'vue-router'
import LogsView from './views/LogsView.vue'

export default createRouter({
	history: createWebHashHistory(),
	routes: [
		{ path: '/', component: LogsView, name: 'logs' },
	],
})
