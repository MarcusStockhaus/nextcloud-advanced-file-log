const path = require('path')
const { VueLoaderPlugin } = require('vue-loader')

module.exports = {
	mode: process.env.NODE_ENV || 'production',
	entry: {
		main: path.join(__dirname, 'src', 'main.js'),
		'preview-logger': path.join(__dirname, 'src', 'preview-logger.js'),
	},
	output: {
		path: path.join(__dirname, 'js'),
		filename: 'advanced_file_log-[name].js',
		clean: true,
	},
	module: {
		rules: [
			{
				test: /\.vue$/,
				loader: 'vue-loader',
			},
			{
				test: /\.js$/,
				loader: 'babel-loader',
				exclude: /node_modules/,
			},
			{
				test: /\.css$/,
				use: ['style-loader', 'css-loader'],
			},
		],
	},
	plugins: [
		new VueLoaderPlugin(),
	],
	resolve: {
		extensions: ['.js', '.vue'],
		alias: {
			vue: path.resolve(__dirname, 'node_modules/vue/dist/vue.esm-bundler.js'),
		},
	},
	externals: {
		// Use Nextcloud's provided Vue instance at runtime
	},
}
