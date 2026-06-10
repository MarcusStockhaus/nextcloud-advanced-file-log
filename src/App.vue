<template>
	<NcContent app-name="advanced_file_log">
		<NcAppNavigation>
			<template #list>

				<!-- User -->
				<li class="nav-section">
					<span class="nav-section-title">{{ t('advanced_file_log', 'User') }}</span>
					<NcSelect
						v-model="filters.userObj"
						:options="userOptions"
						:placeholder="t('advanced_file_log', 'All users')"
						:clearable="true"
						:searchable="true"
						label="label"
						class="nav-select" />
				</li>

				<!-- File -->
				<li class="nav-section">
					<span class="nav-section-title">{{ t('advanced_file_log', 'File') }}</span>
					<NcSelect
						v-model="filters.fileObj"
						:options="fileOptions"
						:placeholder="t('advanced_file_log', 'All files')"
						:clearable="true"
						:searchable="true"
						:filter-by="fileFilterFn"
						label="label"
						class="nav-select">
						<template #option="{ label, path }">
							<span :title="path">{{ label }}</span>
						</template>
					</NcSelect>
				</li>

				<!-- Date range -->
				<li class="nav-section">
					<span class="nav-section-title">{{ t('advanced_file_log', 'Date range') }}</span>
					<div class="date-row">
						<label class="date-label">{{ t('advanced_file_log', 'From') }}</label>
						<input v-model="filters.dateFrom" type="date" class="nav-date-input" />
					</div>
					<div class="date-row">
						<label class="date-label">{{ t('advanced_file_log', 'To') }}</label>
						<input v-model="filters.dateTo" type="date" class="nav-date-input" />
					</div>
				</li>

				<!-- Action -->
				<li class="nav-section">
					<span class="nav-section-title">{{ t('advanced_file_log', 'Action') }}</span>
					<NcSelect
						v-model="filters.actionObjs"
						:options="actionOptions"
						:placeholder="t('advanced_file_log', 'All')"
						:multiple="true"
						:clearable="true"
						label="label"
						class="nav-select" />
				</li>

				<!-- Client -->
				<li class="nav-section">
					<span class="nav-section-title">{{ t('advanced_file_log', 'Client') }}</span>
					<NcSelect
						v-model="filters.clientObjs"
						:options="clientOptions"
						:placeholder="t('advanced_file_log', 'All')"
						:multiple="true"
						:clearable="true"
						label="label"
						class="nav-select" />
				</li>

				<!-- Reset -->
				<li v-if="hasFilters" class="nav-section">
					<button class="reset-btn" @click="resetFilters">
						✕ {{ t('advanced_file_log', 'Reset filters') }}
					</button>
				</li>

			</template>
		</NcAppNavigation>

		<NcAppContent>
			<LogsView :filters="computedFilters" />
		</NcAppContent>
	</NcContent>
</template>

<script>
import { NcContent, NcAppNavigation, NcAppContent, NcSelect } from '@nextcloud/vue'
import LogsView from './views/LogsView.vue'
import { getUsers, getFiles } from './api.js'

export default {
	name: 'App',
	components: { NcContent, NcAppNavigation, NcAppContent, NcSelect, LogsView },
	data() {
		return {
			userList: [],
			fileList: [],
			filters: {
				userObj: null,
				actionObjs: [],
				clientObjs: [],
				fileObj: null,
				dateFrom: '',
				dateTo: '',
			},
			actionOptions: [
				{ label: '⬇ Download', value: 'download' },
				{ label: '👁 Preview', value: 'preview' },
				{ label: '🔗 Direct Link', value: 'direct_download' },
			],
			clientOptions: [
				{ label: '🌐 Web', value: 'web' },
				{ label: '📱 iOS', value: 'ios' },
				{ label: '🤖 Android', value: 'android' },
				{ label: '🖥 Desktop', value: 'desktop' },
			],
		}
	},
	computed: {
		userOptions() {
			return this.userList.map(u => ({
				label: u.display_name || (u.user_id !== '__anonymous__' ? u.user_id : null) || '—',
				value: u.user_id || '__anonymous__',
			}))
		},
		fileOptions() {
			return this.fileList.map(f => ({
				label: f.file_name,
				value: f.file_path || ('n:' + f.file_name),
				path: this.filePath(f.file_path),
			}))
		},
		hasFilters() {
			const f = this.filters
			return f.userObj || f.actionObjs.length || f.clientObjs.length || f.fileObj || f.dateFrom || f.dateTo
		},
		computedFilters() {
			const f = this.filters
			return {
				user: f.userObj?.value ?? '',
				actions: f.actionObjs.map(a => a.value),
				clients: f.clientObjs.map(c => c.value),
				fileFilter: f.fileObj?.value ?? null,
				dateFrom: f.dateFrom,
				dateTo: f.dateTo,
			}
		},
	},
	async created() {
		const [usersRes, filesRes] = await Promise.allSettled([getUsers(), getFiles()])
		if (usersRes.status === 'fulfilled') this.userList = usersRes.value?.users ?? []
		if (filesRes.status === 'fulfilled') this.fileList = filesRes.value?.files ?? []

		// Pre-select file filter when navigating from the file action (e.g. ?file_id=123)
		const fileIdParam = new URLSearchParams(window.location.search).get('file_id')
		if (fileIdParam && this.fileList.length) {
			const file = this.fileList.find(f => String(f.file_id) === fileIdParam)
			if (file) {
				this.filters.fileObj = {
					label: file.file_name,
					value: file.file_path || ('n:' + file.file_name),
					path: this.filePath(file.file_path),
				}
			}
		}
	},
	methods: {
		resetFilters() {
			this.filters = {
				userObj: null,
				actionObjs: [],
				clientObjs: [],
				fileObj: null,
				dateFrom: '',
				dateTo: '',
			}
		},
		fileFilterFn(option, label, search) {
			return (label || '').toLowerCase().includes(search.toLowerCase())
		},
		filePath(filePath) {
			if (!filePath) return '';
			const m = filePath.match(/^\/[^/]+\/files\/(.+)$/);
			const clean = (m ? m[1] : filePath).replace(/^\/+/, '');
			return '/' + clean;
		},
	},
}
</script>

<style>
/* Fix: NC's NcContent sets width:calc(100% - margin*2) on #content-vue (position:fixed).
   In admin settings context, #content-vue starts at left=308px (NC admin sidebar width),
   so the original formula overflows the viewport by 292px.
   Correct formula: subtract --navigation-width (our NcAppNavigation = 300px) so that
   left(308) + width(1973) + right-margin(8) = viewport(2289). */
#content-vue.app-advanced_file_log {
	width: calc(100% - var(--navigation-width, 0px) - var(--body-container-margin, 8px) * 2) !important;
}

.nav-section {
	list-style: none;
	padding: 10px 16px 12px;
	border-bottom: 1px solid var(--color-border-dark);
}
.nav-section-title {
	display: block;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	color: var(--color-text-maxcontrast);
	margin-bottom: 8px;
}
.nav-select {
	width: 100%;
}
/* Make NcSelect fill the sidebar width */
.nav-select .vs__dropdown-toggle {
	width: 100%;
}
.date-row {
	margin-bottom: 6px;
}
.date-label {
	display: block;
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	margin-bottom: 3px;
}
/* Match NcSelect toggle appearance — !important needed to override NC global input styles */
input.nav-date-input[type="date"] {
	width: 100% !important;
	box-sizing: border-box !important;
	min-height: 38px !important;
	padding: 0 10px !important;
	border: 0.666667px solid rgb(125, 125, 125) !important;
	border-radius: 8px !important;
	background-color: transparent !important;
	background-image: none !important;
	color: var(--color-main-text) !important;
	font-size: 13px !important;
	cursor: pointer;
	appearance: none;
	-webkit-appearance: none;
	box-shadow: none !important;
	margin: 0 !important;
}
input.nav-date-input[type="date"]:hover,
input.nav-date-input[type="date"]:focus {
	outline: none !important;
	border-color: rgb(125, 125, 125) !important;
	box-shadow: 0 -1px rgb(125, 125, 125), 0 0 0 1px color-mix(in srgb, rgb(125, 125, 125), 65% transparent) !important;
}
.reset-btn {
	width: 100%;
	padding: 7px 12px;
	border: 1px solid var(--color-error);
	border-radius: 6px;
	background: transparent;
	color: var(--color-error);
	font-size: 12px;
	cursor: pointer;
	font-weight: 600;
}
.reset-btn:hover { background: var(--color-error); color: #fff; }
</style>
