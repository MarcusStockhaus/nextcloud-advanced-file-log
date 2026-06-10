import axios from '@nextcloud/axios'
import { generateUrl, generateOcsUrl } from '@nextcloud/router'

const OCS = '/apps/advanced_file_log/api/v1'

export async function getLogs(params = {}) {
	const { data } = await axios.get(generateOcsUrl(OCS + '/logs'), { params })
	return data.ocs?.data ?? data
}

export async function getLogsByFile(fileId, params = {}) {
	const { data } = await axios.get(generateOcsUrl(OCS + `/logs/file/${fileId}`), { params })
	return data.ocs?.data ?? data
}

export async function getLogsByUser(userId, params = {}) {
	const { data } = await axios.get(generateOcsUrl(OCS + `/logs/user/${encodeURIComponent(userId)}`), { params })
	return data.ocs?.data ?? data
}

export async function getStats() {
	const { data } = await axios.get(generateOcsUrl(OCS + '/stats'))
	return data.ocs?.data ?? data
}

export async function getUsers() {
	const { data } = await axios.get(generateOcsUrl(OCS + '/users'))
	return data.ocs?.data ?? data
}

export async function getFiles() {
	const { data } = await axios.get(generateOcsUrl(OCS + '/files'))
	return data.ocs?.data ?? data
}

// logView is a regular (non-OCS) POST route
export async function logView(payload) {
	const { data } = await axios.post(generateUrl('/apps/advanced_file_log/api/v1/log-view'), payload)
	return data
}
