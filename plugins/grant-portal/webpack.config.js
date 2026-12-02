/**
 * Webpack config for Grant Portal.
 *
 * Extends the default @wordpress/scripts config and adds:
 * - One entry per file: every assets/js/*.js and assets/scss/*.scss
 *   is built automatically, no need to list files here.
 *     assets/js/program-details.js  -> build/js/program-details.js
 *     assets/scss/admin.scss        -> build/css/admin.css
 * - Files starting with "_" (e.g. _variables.scss) are partials:
 *   they are imported by other files, not built on their own.
 * - One entry per block: every blocks/{name}/ folder with a block.json
 *   is built to build/blocks/{name}/ (index.js, index.css, block.json,
 *   render.php, and view.js for front-end behaviour if the block has one),
 *   ready for register_block_type().
 * - Production optimisations: minified JS and CSS, comments and
 *   console.* calls removed, no empty JS files for SCSS entries.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const CopyWebpackPlugin = require( 'copy-webpack-plugin' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const MiniCssExtractPlugin = require( 'mini-css-extract-plugin' );
const RemoveEmptyScriptsPlugin = require( 'webpack-remove-empty-scripts' );
const TerserPlugin = require( 'terser-webpack-plugin' );
const rtlcss = require( 'rtlcss' );
const { sources } = require( 'webpack' );

const isProduction = process.env.NODE_ENV === 'production';

/**
 * Creates a right-to-left copy of every CSS file, next to it:
 * build/css/admin.css -> build/css/admin-rtl.css
 *
 * Replaces the default RTL plugin, which names files after the
 * entry (js/...) and so put them in the wrong folder.
 */
class RtlCssNextToSourcePlugin {
	apply( compiler ) {
		compiler.hooks.thisCompilation.tap( 'RtlCss', ( compilation ) => {
			compilation.hooks.processAssets.tap(
				{
					name: 'RtlCss',
					stage: compilation.constructor
						.PROCESS_ASSETS_STAGE_OPTIMIZE_SIZE,
				},
				( assets ) => {
					Object.keys( assets )
						.filter(
							( file ) =>
								file.endsWith( '.css' ) &&
								! file.endsWith( '-rtl.css' )
						)
						.forEach( ( file ) => {
							const css = assets[ file ].source().toString();
							compilation.emitAsset(
								file.replace( /\.css$/, '-rtl.css' ),
								new sources.RawSource( rtlcss.process( css ) )
							);
						} );
				}
			);
		} );
	}
}

/**
 * Builds one webpack entry per file in a folder.
 *
 * @param {string} folder    Source folder, relative to this file.
 * @param {string} extension File extension to pick up, e.g. ".js".
 * @param {string} outputDir Folder inside build/ for the output.
 * @return {Object} Entries, e.g. { 'js/program-details': './assets/js/program-details.js' }.
 */
const getEntries = ( folder, extension, outputDir ) => {
	const dir = path.resolve( __dirname, folder );

	if ( ! fs.existsSync( dir ) ) {
		return {};
	}

	return fs
		.readdirSync( dir )
		.filter(
			( file ) => file.endsWith( extension ) && ! file.startsWith( '_' )
		)
		.reduce( ( entries, file ) => {
			const name = path.basename( file, extension );
			entries[ `${ outputDir }/${ name }` ] = path.join( dir, file );
			return entries;
		}, {} );
};

/**
 * Builds the webpack entries for each block: blocks/{name}/index.js (editor)
 * and, when present, blocks/{name}/view.js (front end).
 *
 * @return {Object} Entries, e.g. { 'blocks/program-deadline/index': './blocks/program-deadline/index.js' }.
 */
const getBlockEntries = () => {
	const dir = path.resolve( __dirname, 'blocks' );

	if ( ! fs.existsSync( dir ) ) {
		return {};
	}

	return fs
		.readdirSync( dir )
		.filter( ( name ) =>
			fs.existsSync( path.join( dir, name, 'block.json' ) )
		)
		.reduce( ( entries, name ) => {
			[ 'index', 'view' ].forEach( ( file ) => {
				const source = path.join( dir, name, `${ file }.js` );

				if ( fs.existsSync( source ) ) {
					entries[ `blocks/${ name }/${ file }` ] = source;
				}
			} );
			return entries;
		}, {} );
};

module.exports = {
	...defaultConfig,

	entry: {
		...getEntries( 'assets/js', '.js', 'js' ),
		...getEntries( 'assets/scss', '.scss', 'css' ),
		...getBlockEntries(),
	},

	module: {
		...defaultConfig.module,
		rules: [
			...defaultConfig.module.rules,
			// Stylesheets always have side effects. Some packages (e.g.
			// @wordpress/dataviews) say "sideEffects": false, which would make
			// webpack silently drop their imported CSS.
			{
				test: /\.(sc|sa|c)ss$/,
				sideEffects: true,
			},
		],
	},

	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
		clean: true,
	},

	plugins: [
		// Keep every default plugin except the CSS extractor and the RTL
		// plugin, which are replaced below.
		...defaultConfig.plugins.filter(
			( plugin ) =>
				! ( plugin instanceof MiniCssExtractPlugin ) &&
				plugin.constructor.name !== 'RtlCssPlugin'
		),

		// Put all CSS in build/css/, including CSS imported from a JS file.
		// Note: give JS and SCSS entries different names, otherwise
		// js/foo.js (importing CSS) and scss/foo.scss both write css/foo.css.
		new MiniCssExtractPlugin( {
			filename: ( { chunk } ) =>
				`${ chunk.name.replace( /^js\//, 'css/' ) }.css`,
		} ),

		new RtlCssNextToSourcePlugin(),

		// Copy each block's block.json and render.php next to its built files.
		new CopyWebpackPlugin( {
			patterns: [
				{
					from: '*/{block.json,render.php}',
					context: path.resolve( __dirname, 'blocks' ),
					to: 'blocks/[path][name][ext]',
					noErrorOnMissing: true,
				},
			],
		} ),

		// SCSS entries make an empty .js file as a side effect: delete it.
		new RemoveEmptyScriptsPlugin( {
			stage: RemoveEmptyScriptsPlugin.STAGE_AFTER_PROCESS_PLUGINS,
		} ),
	],

	optimization: {
		...defaultConfig.optimization,

		// The default config moves any file named style.scss into a separate
		// "style-*" chunk (made for blocks), which renames css/style.css to
		// css/style-style.css. We name our own outputs, so turn that off.
		splitChunks: false,

		minimize: isProduction,
		minimizer: [
			new TerserPlugin( {
				parallel: true,
				extractComments: false, // No separate .LICENSE.txt files.
				terserOptions: {
					format: {
						// Remove all comments except "translators:" ones,
						// which WordPress needs to translate strings.
						comments: /translators:/i,
					},
					compress: {
						passes: 2,
						drop_console: true,
						drop_debugger: true,
					},
					mangle: {
						// Keep i18n function names so translations are found.
						reserved: [ '__', '_n', '_nx', '_x' ],
					},
				},
			} ),
		],
	},

	// Source maps only while developing (npm run start).
	devtool: isProduction ? false : 'source-map',

	performance: {
		hints: isProduction ? 'warning' : false,
	},
};
