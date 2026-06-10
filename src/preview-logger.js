/**
 * Advanced File Log — Preview Logger
 * Intercepts OCA.Viewer.open() to log file preview events.
 * Also registers an admin file action to jump to the filtered log view.
 */

import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import { registerFileAction } from '@nextcloud/files'

// Register admin-only file action: "File Access Log" in the three-dot menu
try {
	registerFileAction({
		id: 'advanced-file-log-view',
		displayName: () => 'File Access Log',
		iconSvgInline: () => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
			<path fill="currentColor" d="M13 9h-2V7h2m0 10h-2v-6h2m-1-9A10 10 0 0 0 2 12a10 10 0 0 0 10 10 10 10 0 0 0 10-10A10 10 0 0 0 12 2Z"/>
		</svg>`,
		enabled: () => !!window.OC?.isUserAdmin?.(),
		exec: async ({ nodes }) => {
			const node = nodes[0]
			const fileId = node?.fileid ?? node?.attributes?.fileid
			if (!fileId) return null
			const url = generateUrl('/settings/admin/advanced_file_log') + '?file_id=' + fileId
			window.open(url, '_blank')
			return null
		},
		order: 999,
	})
} catch (e) {
	// Silently ignore if file actions API is unavailable
}

let _lastLoggedKey = ''
let _lastLoggedTs = 0
let _patched = false

const logPreview = async (fileInfo, path) => {
	try {
		const fileId = fileInfo?.id
			|| fileInfo?.fileid
			|| fileInfo?.attributes?.fileid
			|| 0

		const fileName = fileInfo?.name
			|| fileInfo?.basename
			|| fileInfo?.attributes?.name
			|| (path ? path.split('/').pop() : '')
			|| ''

		const filePath = fileInfo?.path
			|| fileInfo?.attributes?.path
			|| path
			|| ''

		if (!fileId && !fileName) return

		// Deduplicate within 3 seconds
		const key = `${fileId}:${fileName}`
		const now = Date.now()
		if (_lastLoggedKey === key && now - _lastLoggedTs < 3000) return
		_lastLoggedKey = key
		_lastLoggedTs = now

		await axios.post(generateOcsUrl('/apps/advanced_file_log/api/v1/log-view'), {
			fileId: parseInt(fileId) || 0,
			fileName,
			filePath,
			action: 'preview',
		})
	} catch (e) {
		// Silent
	}
}

const patchViewer = (viewer) => {
	if (_patched || !viewer?.open) return
	_patched = true
	const original = viewer.open.bind(viewer)
	viewer.open = function(options) {
		logPreview(options?.fileInfo, options?.path)
		return original(options)
	}
}

const startWatching = () => {
	// If viewer already exists, patch now
	if (window.OCA?.Viewer?.open) {
		patchViewer(window.OCA.Viewer)
		return
	}

	// Intercept OCA object creation
	if (!window.OCA) window.OCA = {}

	const ocaDescriptor = Object.getOwnPropertyDescriptor(window.OCA, 'Viewer')
	// Only define if not already an accessor property
	if (!ocaDescriptor || ocaDescriptor.value !== undefined) {
		let _viewer = ocaDescriptor?.value ?? null
		Object.defineProperty(window.OCA, 'Viewer', {
			configurable: true,
			enumerable: true,
			get() { return _viewer },
			set(v) {
				_viewer = v
				if (v?.open) setTimeout(() => patchViewer(v), 50)
			},
		})
	}

	// Polling fallback (covers cases where defineProperty doesn't catch it)
	let attempts = 0
	const poll = setInterval(() => {
		attempts++
		if (window.OCA?.Viewer?.open) {
			patchViewer(window.OCA.Viewer)
			clearInterval(poll)
		}
		if (attempts > 100 || _patched) clearInterval(poll)
	}, 300)
}

// Single entry point, runs once after DOM is ready
if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', startWatching, { once: true })
} else {
	startWatching()
}
