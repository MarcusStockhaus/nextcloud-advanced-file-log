<template>
	<div class="logs-view">
		<!-- Sticky header bar — same style as NC file list -->
		<div class="logs-header-bar">
			<h2 class="logs-title">
				{{ t('advanced_file_log', 'File Access Log') }}
			</h2>
			<span class="total-badge">{{ total }}</span>
		</div>

		<!-- Table area -->
		<div class="logs-body">
			<div v-if="loading" class="log-empty">{{ t('advanced_file_log', 'Loading...') }}</div>

			<template v-else>
				<table v-if="logs.length" class="log-table">
					<thead>
						<tr>
							<th class="sortable" :class="sortClass('timestamp')" @click="sortBy('timestamp')">{{ t('advanced_file_log', 'Date / Time') }}<span class="sort-icon">{{ sortIcon('timestamp') }}</span></th>
							<th class="sortable" :class="sortClass('user')" @click="sortBy('user')">{{ t('advanced_file_log', 'User') }}<span class="sort-icon">{{ sortIcon('user') }}</span></th>
							<th class="sortable" :class="sortClass('file_name')" @click="sortBy('file_name')">{{ t('advanced_file_log', 'File') }}<span class="sort-icon">{{ sortIcon('file_name') }}</span></th>
							<th class="sortable" :class="sortClass('action')" @click="sortBy('action')">{{ t('advanced_file_log', 'Action') }}<span class="sort-icon">{{ sortIcon('action') }}</span></th>
							<th class="sortable" :class="sortClass('client')" @click="sortBy('client')">{{ t('advanced_file_log', 'Client') }}<span class="sort-icon">{{ sortIcon('client') }}</span></th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="log in logs" :key="log.id">
							<td class="col-time">{{ formatTime(log.timestamp) }}</td>
							<td>{{ log.display_name || log.user_id || '—' }}</td>
							<td class="col-file" :title="pathLabel(log.file_path)">{{ log.file_name }}</td>
							<td class="col-action">
								<span :class="['action-badge', 'action-' + log.action]">
									{{ actionLabel(log.action) }}
								</span>
							</td>
							<td class="col-client" :title="(log.ip_address || '') + (log.user_agent ? '\n' + log.user_agent : '')">{{ clientLabel(log.client_type) }}</td>
						</tr>
					</tbody>
				</table>

				<div v-else class="log-empty">{{ t('advanced_file_log', 'No entries found.') }}</div>

				<div v-if="total > 0" class="log-pagination">
					<span class="page-info">
						{{ offset + 1 }}–{{ Math.min(offset + limit, total) }} {{ t('advanced_file_log', 'of') }} {{ total }}
					</span>
					<button class="page-btn" :disabled="offset === 0" @click="prevPage">&#8592;</button>
					<button class="page-btn" :disabled="offset + limit >= total" @click="nextPage">&#8594;</button>
				</div>
			</template>
		</div>
	</div>
</template>

<script>
import { getLogs } from '../api.js'

const ACTION_LABELS = { download: '⬇ Download', preview: '👁 Preview', direct_download: '🔗 Direct Link' }
const CLIENT_LABELS = { web: '🌐 Web', ios: '📱 iOS', android: '🤖 Android', desktop: '🖥 Desktop', unknown: '?' }

export default {
	name: 'LogsView',
	props: {
		filters: { type: Object, default: () => ({}) },
	},
	data() {
		return { logs: [], total: 0, loading: true, offset: 0, limit: 50, sortCol: 'timestamp', sortDir: 'desc' }
	},
	watch: {
		filters: {
			deep: true,
			handler() { this.offset = 0; this.fetchLogs() },
		},
	},
	created() { this.fetchLogs() },
	methods: {
		async fetchLogs() {
			this.loading = true
			try {
				const f = this.filters
				const params = { limit: this.limit, offset: this.offset }
				if (f.user) params.user_id = f.user
				if (f.fileFilter) {
					if (f.fileFilter.startsWith('n:')) {
						params.file_name = f.fileFilter.substring(2)
					} else {
						params.file_path = f.fileFilter
					}
				}
				if (f.actions?.length) params.actions = f.actions.join(',')
				if (f.clients?.length) params.clients = f.clients.join(',')
				if (f.dateFrom) params.date_from = Math.floor(new Date(f.dateFrom).getTime() / 1000)
				if (f.dateTo) params.date_to = Math.floor(new Date(f.dateTo + 'T23:59:59').getTime() / 1000)
				params.sort_col = this.sortCol
				params.sort_dir = this.sortDir
				const result = await getLogs(params)
				const rows = result.logs ?? []
				this.logs = rows
				this.total = result.total ?? 0
			} catch (e) {
				console.error(e)
			} finally {
				this.loading = false
			}
		},
		prevPage() { this.offset = Math.max(0, this.offset - this.limit); this.fetchLogs() },
		nextPage() { this.offset += this.limit; this.fetchLogs() },
		sortBy(col) {
			if (this.sortCol === col) {
				this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc'
			} else {
				this.sortCol = col
				this.sortDir = col === 'timestamp' ? 'desc' : 'asc'
			}
			this.offset = 0
			this.fetchLogs()
		},
		sortIcon(col) { return this.sortCol === col ? (this.sortDir === 'asc' ? ' ▲' : ' ▼') : '' },
		sortClass(col) { return this.sortCol === col ? 'sort-active' : '' },
		formatTime(ts) { return ts ? new Date(ts * 1000).toLocaleString() : '—' },
		actionLabel(a) { return ACTION_LABELS[a] ?? a },
		clientLabel(c) { return CLIENT_LABELS[c] ?? c },
		/** Strip NC internal prefix → always return /Folder/Sub/file.pdf with leading slash */
		pathLabel(filePath) {
			if (!filePath) return '';
			const m = filePath.match(/^\/[^/]+\/files\/(.+)$/);
			const clean = (m ? m[1] : filePath).replace(/^\/+/, '');
			return '/' + clean;
		},
	},
}
</script>

<style scoped>
.logs-view {
}

/* Sticky header — matches NC file list height and style */
.logs-header-bar {
	display: flex;
	align-items: center;
	gap: 12px;
	height: 60px;
	padding: 0 20px;
	position: sticky;
	top: 0;
	z-index: 10;
	background: var(--color-main-background);
	border-bottom: 1px solid var(--color-border);
	/* Left padding accounts for the nav toggle button */
	padding-left: 54px;
}

.logs-title {
	font-size: 20px;
	font-weight: 700;
	margin: 0;
	white-space: nowrap;
}

.total-badge {
	background: var(--color-primary-element);
	color: #fff;
	padding: 2px 10px;
	border-radius: 12px;
	font-size: 12px;
	font-weight: 600;
	white-space: nowrap;
}

/* Content area — NC app-content handles scrolling */
.logs-body {
	padding: 0 20px 20px;
}

.log-empty { padding: 60px; text-align: center; color: var(--color-text-maxcontrast); }

.log-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.log-table th {
	text-align: left;
	padding: 8px 12px;
	position: sticky;
	top: 0;
	background: var(--color-main-background);
	border-bottom: 2px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	white-space: nowrap;
	z-index: 5;
}
.log-table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}
.log-table tr:hover td { background: var(--color-background-hover); }

.sortable { cursor: pointer; user-select: none; }
.sortable:hover { color: var(--color-main-text); background: var(--color-background-hover); }
.sort-active { color: var(--color-primary-element); }
.sort-icon { font-size: 10px; margin-left: 2px; }
.col-time { white-space: nowrap; color: var(--color-text-maxcontrast); font-size: 12px; }
.col-file { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.col-action { white-space: nowrap; }
.col-client { white-space: nowrap; }

.action-badge {
	display: inline-block; padding: 2px 8px; border-radius: 12px;
	font-size: 11px; font-weight: 600;
}
.action-download { background: #dbeafe; color: #1d4ed8; }
.action-preview { background: #d1fae5; color: #065f46; }
.action-direct_download { background: #fef3c7; color: #92400e; }

.log-pagination {
	display: flex; align-items: center; gap: 8px;
	padding: 12px 0;
}
.page-info { margin-right: auto; color: var(--color-text-maxcontrast); font-size: 12px; }
.page-btn {
	padding: 5px 14px; border: 1px solid var(--color-border); border-radius: 6px;
	background: var(--color-main-background); color: var(--color-main-text);
	cursor: pointer; font-size: 14px;
}
.page-btn:disabled { opacity: 0.4; cursor: default; }
</style>
