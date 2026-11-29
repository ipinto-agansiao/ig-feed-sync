<?php
/**
 * Plugin Name: IG Feed Sync
 * Description: Instagram post grid fed by n8n (Apify). n8n sends the posts to the REST API; the plugin stores them and shows them with the [igfs_feed] shortcode.
 * Version: 1.15.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: ig-feed-sync
 * Domain Path: /languages
 * Update URI: https://github.com/ipinto-agansiao/ig-feed-sync
 *
 * @package IG_Feed_Sync
 */

defined( 'ABSPATH' ) || exit;

define( 'IGFS_VERSION', '1.15.0' );
define( 'IGFS_CPT', 'igfs_post' );
// Repositório público de onde os sites recebem as atualizações (releases do GitHub).
define( 'IGFS_UPDATE_REPO', 'https://github.com/ipinto-agansiao/ig-feed-sync/' );

/**
 * Atualizações a partir do GitHub: o WordPress mostra "Atualizar agora" quando há uma release nova.
 */
function igfs_updates() {
	if ( false !== strpos( IGFS_UPDATE_REPO, 'GITHUB_USER' ) ) {
		return; // Repositório ainda por configurar.
	}
	require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
	\YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker( IGFS_UPDATE_REPO, __FILE__, 'ig-feed-sync' )
		->getVcsApi()->enableReleaseAssets();
}
igfs_updates();

/**
 * Gera a chave de acesso na ativação, se ainda não existir.
 */
function igfs_activate() {
	if ( ! get_option( 'igfs_key' ) ) {
		update_option( 'igfs_key', wp_generate_password( 48, false ), false );
	}
}
register_activation_hook( __FILE__, 'igfs_activate' );

/**
 * Meta query das publicações de uma conta. Publicações antigas (antes de haver
 * várias contas) não têm conta: são da principal.
 *
 * @param string $account Conta.
 * @return array
 */
function igfs_account_meta_query( $account ) {
	$by_account = array(
		'key'   => '_igfs_account',
		'value' => $account,
	);
	return array_key_first( igfs_accounts() ) === $account ? array(
		'relation' => 'OR',
		$by_account,
		array(
			'key'     => '_igfs_account',
			'compare' => 'NOT EXISTS',
		),
	) : array( $by_account );
}

/**
 * Contas de uma publicação. Sem conta gravada, é da principal.
 *
 * @param int $post_id Publicação.
 * @return string[]
 */
function igfs_post_accounts( $post_id ) {
	$accounts = array_values( array_unique( array_filter( (array) get_post_meta( $post_id, '_igfs_account' ), 'is_string' ) ) );
	return $accounts ? $accounts : array_filter( array( (string) array_key_first( igfs_accounts() ) ) );
}

/**
 * Junta uma conta às da publicação, sem tirar as que já tem.
 *
 * @param int    $post_id Publicação.
 * @param string $account Conta.
 */
function igfs_add_account( $post_id, $account ) {
	$current = igfs_post_accounts( $post_id );
	if ( in_array( $account, $current, true ) ) {
		return;
	}
	if ( ! get_post_meta( $post_id, '_igfs_account' ) ) {
		// Publicação antiga sem conta: grava a principal antes, para não sair da grelha dela.
		foreach ( $current as $name ) {
			add_post_meta( $post_id, '_igfs_account', $name );
		}
	}
	add_post_meta( $post_id, '_igfs_account', $account );
}

/**
 * Número de publicações publicadas de uma conta.
 *
 * @param string $account Conta.
 * @return int
 */
function igfs_account_count( $account ) {
	$query = new WP_Query(
		array(
			'post_type'      => IGFS_CPT,
			'post_status'    => 'publish',
			'meta_query'     => igfs_account_meta_query( $account ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	return (int) $query->found_posts;
}

/**
 * Coluna "Conta" na lista de publicações (só com mais de uma conta).
 *
 * @param array $columns Colunas.
 * @return array
 */
function igfs_list_columns( $columns ) {
	if ( count( igfs_accounts() ) > 1 ) {
		$columns = array_slice( $columns, 0, 2, true ) + array( 'igfs_account' => __( 'Account', 'ig-feed-sync' ) ) + array_slice( $columns, 2, null, true );
	}
	return $columns;
}
add_filter( 'manage_' . IGFS_CPT . '_posts_columns', 'igfs_list_columns' );

/**
 * Conteúdo da coluna "Conta".
 *
 * @param string $column  Coluna.
 * @param int    $post_id Publicação.
 */
function igfs_list_column( $column, $post_id ) {
	if ( 'igfs_account' !== $column ) {
		return;
	}
	echo esc_html( implode( ', ', igfs_post_accounts( $post_id ) ) );
}
add_action( 'manage_' . IGFS_CPT . '_posts_custom_column', 'igfs_list_column', 10, 2 );

/**
 * Filtro por conta por cima da lista de publicações.
 *
 * @param string $post_type Tipo de conteúdo.
 */
function igfs_list_filter( $post_type ) {
	$accounts = array_keys( igfs_accounts() );
	if ( IGFS_CPT !== $post_type || count( $accounts ) < 2 ) {
		return;
	}
	$current = isset( $_GET['igfs_account'] ) ? sanitize_text_field( wp_unslash( $_GET['igfs_account'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<label class="screen-reader-text" for="igfs-filter-account"><?php esc_html_e( 'Filter by account', 'ig-feed-sync' ); ?></label>
	<select name="igfs_account" id="igfs-filter-account">
		<option value=""><?php esc_html_e( 'All accounts', 'ig-feed-sync' ); ?></option>
		<?php foreach ( $accounts as $name ) : ?>
			<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $current, $name ); ?>><?php echo esc_html( $name ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}
add_action( 'restrict_manage_posts', 'igfs_list_filter' );

/**
 * Aplica o filtro por conta à lista de publicações.
 *
 * @param WP_Query $query Consulta.
 */
function igfs_list_filter_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || IGFS_CPT !== $query->get( 'post_type' ) || empty( $_GET['igfs_account'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$account = igfs_account( sanitize_text_field( wp_unslash( $_GET['igfs_account'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $account ) {
		$query->set( 'meta_query', igfs_account_meta_query( $account ) );
	}
}
add_action( 'pre_get_posts', 'igfs_list_filter_query' );

/**
 * Tipo de conteúdo das publicações (sem páginas públicas).
 */
function igfs_register_cpt() {
	register_post_type(
		IGFS_CPT,
		array(
			'labels'              => array(
				'name'          => __( 'Instagram', 'ig-feed-sync' ),
				'singular_name' => __( 'Instagram post', 'ig-feed-sync' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'exclude_from_search' => true,
			'menu_icon'           => 'dashicons-instagram',
			'supports'            => array( 'title', 'editor', 'thumbnail' ),
		)
	);
}
add_action( 'init', 'igfs_register_cpt' );

/**
 * Traduções incluídas no plugin (languages/). As de wp-content/languages/plugins/ têm prioridade.
 */
function igfs_load_textdomain() {
	load_plugin_textdomain( 'ig-feed-sync', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'igfs_load_textdomain', 0 );

/**
 * Caixa "Instagram" no editor: permite adicionar publicações à mão
 * (ex.: colaborações com restrição de idade que o Apify não consegue ler).
 */
function igfs_add_meta_box() {
	add_meta_box( 'igfs_meta', __( 'Instagram', 'ig-feed-sync' ), 'igfs_meta_box', IGFS_CPT, 'side', 'high' );
}
add_action( 'add_meta_boxes', 'igfs_add_meta_box' );

/**
 * Campos da caixa.
 *
 * @param WP_Post $post Publicação.
 */
function igfs_meta_box( $post ) {
	wp_nonce_field( 'igfs_meta_save', 'igfs_meta_nonce' );
	$type = (string) get_post_meta( $post->ID, '_igfs_type', true );
	?>
	<p><label for="igfs_url"><?php esc_html_e( 'Post link', 'ig-feed-sync' ); ?></label>
	<input type="url" id="igfs_url" name="igfs_url" class="widefat" placeholder="https://www.instagram.com/p/..." value="<?php echo esc_attr( get_post_meta( $post->ID, '_igfs_url', true ) ); ?>"></p>
	<p><label for="igfs_type"><?php esc_html_e( 'Type', 'ig-feed-sync' ); ?></label>
	<select id="igfs_type" name="igfs_type" class="widefat">
		<option value="Image" <?php selected( $type, 'Image' ); ?>><?php esc_html_e( 'Image', 'ig-feed-sync' ); ?></option>
		<option value="Sidecar" <?php selected( $type, 'Sidecar' ); ?>><?php esc_html_e( 'Carousel', 'ig-feed-sync' ); ?></option>
		<option value="Video" <?php selected( $type, 'Video' ); ?>><?php esc_html_e( 'Video', 'ig-feed-sync' ); ?></option>
	</select></p>
	<?php if ( count( igfs_accounts() ) > 1 ) : ?>
		<?php $current = igfs_post_accounts( $post->ID ); ?>
		<fieldset><legend><?php esc_html_e( 'Accounts', 'ig-feed-sync' ); ?></legend>
			<input type="hidden" name="igfs_accounts_field" value="1">
			<?php foreach ( array_keys( igfs_accounts() ) as $name ) : ?>
				<label style="display:block"><input type="checkbox" name="igfs_accounts[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $current, true ) ); ?>> <?php echo esc_html( $name ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Posts shared between accounts appear in the grid of each checked account. With none checked, the post stays in the main account.', 'ig-feed-sync' ); ?></p>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'The grid image is the featured image. The publish date sets the position in the grid.', 'ig-feed-sync' ); ?></p>
	<?php
}

/**
 * Guarda os campos da caixa.
 *
 * @param int $post_id ID da publicação.
 */
function igfs_meta_save( $post_id ) {
	if ( ! isset( $_POST['igfs_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['igfs_meta_nonce'] ) ), 'igfs_meta_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$type = isset( $_POST['igfs_type'] ) ? sanitize_text_field( wp_unslash( $_POST['igfs_type'] ) ) : 'Image';
	update_post_meta( $post_id, '_igfs_type', in_array( $type, array( 'Image', 'Sidecar', 'Video' ), true ) ? $type : 'Image' );
	if ( isset( $_POST['igfs_accounts_field'] ) ) {
		$wanted = isset( $_POST['igfs_accounts'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['igfs_accounts'] ) ) : array();
		delete_post_meta( $post_id, '_igfs_account' );
		foreach ( array_unique( array_filter( array_map( 'igfs_account', array_filter( $wanted ) ) ) ) as $account ) {
			add_post_meta( $post_id, '_igfs_account', $account );
		}
	}

	// O shortcode impede que o n8n duplique a publicação (e tira-a das "Publicações extra").
	$urls = igfs_extra_urls( isset( $_POST['igfs_url'] ) ? esc_url_raw( wp_unslash( $_POST['igfs_url'] ) ) : '' );
	if ( $urls ) {
		update_post_meta( $post_id, '_igfs_shortcode', key( $urls ) );
		update_post_meta( $post_id, '_igfs_url', current( $urls ) );
	}
}
add_action( 'save_post_' . IGFS_CPT, 'igfs_meta_save' );

/* -------------------------------------------------------------------------
 * Apagar publicações e reset
 * ---------------------------------------------------------------------- */

/**
 * Ao apagar definitivamente uma publicação, apaga também as imagens que foram
 * carregadas para ela (capa e carrossel). Imagens da biblioteca ligadas a outros
 * conteúdos não são tocadas.
 *
 * @param int     $post_id Publicação.
 * @param WP_Post $post    Publicação.
 */
function igfs_delete_post_images( $post_id, $post ) {
	if ( IGFS_CPT !== $post->post_type ) {
		return;
	}
	$ids = get_children(
		array(
			'post_parent' => $post_id,
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'fields'      => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_attachment( (int) $id, true );
	}
}
add_action( 'before_delete_post', 'igfs_delete_post_images', 10, 2 );

/**
 * Limpa a cache da página depois de apagar publicações do feed.
 *
 * @param int     $post_id Publicação.
 * @param WP_Post $post    Publicação.
 */
function igfs_deleted_post( $post_id, $post ) {
	if ( IGFS_CPT === $post->post_type ) {
		do_action( 'litespeed_purge_all' );
	}
}
add_action( 'after_delete_post', 'igfs_deleted_post', 10, 2 );
add_action( 'trashed_post', 'igfs_trashed_post' );

/**
 * Mover para o lixo também tira a publicação da grelha: limpa a cache.
 *
 * @param int $post_id Publicação.
 */
function igfs_trashed_post( $post_id ) {
	if ( IGFS_CPT === get_post_type( $post_id ) ) {
		do_action( 'litespeed_purge_all' );
	}
}

/**
 * Ação em massa "Apagar com imagens" na lista de publicações (sem passar pelo lixo).
 *
 * @param array $actions Ações.
 * @return array
 */
function igfs_bulk_actions( $actions ) {
	$actions['igfs_delete'] = __( 'Delete with images (can be imported again)', 'ig-feed-sync' );
	return $actions;
}
add_filter( 'bulk_actions-edit-' . IGFS_CPT, 'igfs_bulk_actions' );

/**
 * Executa a ação em massa "Apagar com imagens".
 *
 * @param string $redirect URL de regresso.
 * @param string $action   Ação.
 * @param int[]  $ids      Publicações selecionadas.
 * @return string
 */
function igfs_handle_bulk_delete( $redirect, $action, $ids ) {
	if ( 'igfs_delete' !== $action ) {
		return $redirect;
	}
	$done = 0;
	foreach ( array_map( 'intval', $ids ) as $id ) {
		if ( IGFS_CPT === get_post_type( $id ) && current_user_can( 'delete_post', $id ) && wp_delete_post( $id, true ) ) {
			++$done;
		}
	}
	return add_query_arg( 'igfs_deleted', $done, $redirect );
}
add_filter( 'handle_bulk_actions-edit-' . IGFS_CPT, 'igfs_handle_bulk_delete', 10, 3 );

/**
 * Apaga todas as publicações (incluindo as do lixo) e as respetivas imagens, as fotos
 * de perfil e o estado de sincronização de todas as contas. As definições e a chave ficam.
 * A próxima execução do n8n volta a importar tudo desde a data inicial de cada conta.
 *
 * @return int Número de publicações apagadas.
 */
function igfs_reset() {
	// shortcut: apaga tudo num só pedido; com milhares de publicações pode exceder o tempo do PHP (voltar a carregar o botão continua).
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
	}
	$ids = get_posts(
		array(
			'post_type'        => IGFS_CPT,
			'post_status'      => 'any',
			'fields'           => 'ids',
			'numberposts'      => -1,
			'suppress_filters' => true,
		)
	);
	$ids = array_merge(
		$ids,
		get_posts(
			array(
				'post_type'        => IGFS_CPT,
				'post_status'      => array( 'trash', 'auto-draft' ),
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}

	foreach ( array_keys( igfs_accounts() ) as $name ) {
		$profile = (array) get_option( igfs_opt( 'igfs_profile', $name ), array() );
		if ( ! empty( $profile['avatar_id'] ) ) {
			wp_delete_attachment( (int) $profile['avatar_id'], true );
		}
		foreach ( array( 'igfs_profile', 'igfs_last_post_at', 'igfs_status', 'igfs_pinned' ) as $option ) {
			delete_option( igfs_opt( $option, $name ) );
		}
	}

	do_action( 'litespeed_purge_all' );
	return count( $ids );
}

/**
 * Botão "Apagar tudo e recomeçar" das definições.
 */
function igfs_reset_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'ig-feed-sync' ) );
	}
	check_admin_referer( 'igfs_reset' );
	$count = igfs_reset();
	wp_safe_redirect( admin_url( 'options-general.php?page=igfs&reset=' . $count ) );
	exit;
}
add_action( 'admin_post_igfs_reset', 'igfs_reset_action' );

/**
 * Avisos depois de apagar ou do reset.
 */
function igfs_delete_notices() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- só mostra um número.
	if ( isset( $_GET['igfs_deleted'] ) ) {
		$n   = absint( $_GET['igfs_deleted'] );
		$msg = sprintf( /* translators: %d: number of posts */ _n( '%d post deleted, with its images.', '%d posts deleted, with their images.', $n, 'ig-feed-sync' ), $n );
	} elseif ( isset( $_GET['reset'] ) && 'igfs' === ( $_GET['page'] ?? '' ) ) {
		$msg = sprintf( /* translators: %d: number of posts */ __( 'Reset done: %d posts and their images were deleted. Run the n8n workflow to import everything again.', 'ig-feed-sync' ), absint( $_GET['reset'] ) );
	}
	// phpcs:enable
	if ( ! empty( $msg ) && current_user_can( 'edit_posts' ) ) {
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $msg ) );
	}
}
add_action( 'admin_notices', 'igfs_delete_notices' );

/* -------------------------------------------------------------------------
 * Contas: a principal (Conta do Instagram) e as "Outras contas".
 * O estado de cada conta (última publicação, perfil) fica em opções próprias;
 * as da principal mantêm os nomes antigos, por compatibilidade.
 * ---------------------------------------------------------------------- */

/**
 * Contas configuradas, [ conta => data inicial ]. A primeira é a principal.
 *
 * @return array<string,string>
 */
function igfs_accounts() {
	$accounts = array();
	$main     = (string) get_option( 'igfs_username', '' );
	if ( '' !== $main ) {
		$accounts[ $main ] = (string) get_option( 'igfs_start_date', '' );
	}
	foreach ( igfs_parse_accounts( (string) get_option( 'igfs_other_accounts', '' ) ) as $name => $date ) {
		if ( ! isset( $accounts[ $name ] ) ) {
			$accounts[ $name ] = $date;
		}
	}
	return $accounts;
}

/**
 * Lê "conta AAAA-MM-DD", uma por linha. Linhas inválidas são ignoradas.
 *
 * @param string $raw Texto.
 * @return array<string,string>
 */
function igfs_parse_accounts( $raw ) {
	$accounts = array();
	foreach ( preg_split( '/\R/', $raw ) as $line ) {
		if ( preg_match( '/^\s*@?([A-Za-z0-9._]{1,30})\s+(\d{4}-\d{2}-\d{2})\s*$/', $line, $m ) ) {
			$accounts[ $m[1] ] = $m[2];
		}
	}
	return $accounts;
}

/**
 * Conta pedida, ou a principal quando vazia. Devolve '' se não estiver configurada.
 *
 * @param string $requested Nome da conta.
 * @return string
 */
function igfs_account( $requested ) {
	$accounts = igfs_accounts();
	if ( '' === (string) $requested ) {
		return $accounts ? (string) array_key_first( $accounts ) : '';
	}
	return isset( $accounts[ $requested ] ) ? (string) $requested : '';
}

/**
 * Nome da opção de uma conta (a principal usa o nome antigo).
 *
 * @param string $name    Opção base (ex.: igfs_last_post_at).
 * @param string $account Conta.
 * @return string
 */
function igfs_opt( $name, $account ) {
	return (string) get_option( 'igfs_username', '' ) === $account ? $name : $name . '__' . strtolower( $account );
}

/* -------------------------------------------------------------------------
 * REST API (usada pelo n8n)
 * ---------------------------------------------------------------------- */

/**
 * Valida o header X-IGFS-Key.
 *
 * @param WP_REST_Request $request Pedido.
 * @return true|WP_Error
 */
function igfs_rest_auth( WP_REST_Request $request ) {
	$key  = (string) get_option( 'igfs_key', '' );
	$sent = (string) $request->get_header( 'x-igfs-key' );
	if ( '' === $key || ! hash_equals( $key, $sent ) ) {
		return new WP_Error( 'igfs_forbidden', 'Chave inválida.', array( 'status' => 401 ) );
	}
	return true;
}

/**
 * Como igfs_rest_auth, mas também exige a sincronização ativa.
 *
 * @param WP_REST_Request $request Pedido.
 * @return true|WP_Error
 */
function igfs_rest_auth_write( WP_REST_Request $request ) {
	$auth = igfs_rest_auth( $request );
	if ( true !== $auth ) {
		return $auth;
	}
	if ( ! get_option( 'igfs_enabled' ) ) {
		return new WP_Error( 'igfs_disabled', 'Sincronização desligada.', array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Regista as rotas igfs/v1.
 */
function igfs_register_routes() {
	register_rest_route(
		'igfs/v1',
		'/state',
		array(
			'methods'             => 'GET',
			'callback'            => 'igfs_rest_state',
			'permission_callback' => 'igfs_rest_auth',
			'args'                => array(
				'account' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);

	register_rest_route(
		'igfs/v1',
		'/posts',
		array(
			'methods'             => 'POST',
			'callback'            => 'igfs_rest_save_post',
			'permission_callback' => 'igfs_rest_auth_write',
			'args'                => array(
				'shortcode' => array(
					'required'          => true,
					'type'              => 'string',
					'pattern'           => '^[A-Za-z0-9_-]{5,40}$',
				),
				'url'       => array(
					'required'          => true,
					'type'              => 'string',
					'validate_callback' => function ( $value ) {
						return is_string( $value ) && 0 === strpos( $value, 'https://www.instagram.com/' );
					},
					'sanitize_callback' => 'esc_url_raw',
				),
				'caption'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_textarea_field',
				),
				'type'      => array(
					'type'    => 'string',
					'default' => 'Image',
					'enum'    => array( 'Image', 'Video', 'Sidecar' ),
				),
				'timestamp' => array(
					'required'          => true,
					'type'              => 'string',
					'validate_callback' => function ( $value ) {
						return is_string( $value ) && false !== strtotime( $value );
					},
				),
				'image_url' => array(
					'required' => true,
					'type'     => 'string',
					'format'   => 'uri',
				),
				'extra'     => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'account'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'images'    => array(
					'type'     => 'array',
					'default'  => array(),
					'maxItems' => 20,
					'items'    => array( 'type' => 'string' ),
				),
			),
		)
	);

	register_rest_route(
		'igfs/v1',
		'/profile',
		array(
			'methods'             => 'POST',
			'callback'            => 'igfs_rest_save_profile',
			'permission_callback' => 'igfs_rest_auth_write',
			'args'                => array(
				'username'    => array(
					'required' => true,
					'type'     => 'string',
					'pattern'  => '^[A-Za-z0-9._]{1,30}$',
				),
				'full_name'   => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'followers'   => array(
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
				),
				'posts_count' => array(
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
				),
				'avatar_url'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'error'       => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				// Shortcodes das publicações fixadas no perfil, pela ordem do Instagram (máx. 3).
				// Sem este parâmetro (ex.: actor intropix), a lista guardada não muda.
				'pinned'      => array(
					'type'     => 'array',
					'maxItems' => 3,
					'items'    => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9_-]{5,40}$',
					),
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'igfs_register_routes' );

/**
 * Estado para o n8n: conta a seguir, desde quando pedir e se está ativo.
 * Regista a hora do pedido. Parâmetro opcional ?account= (vazio = conta principal).
 *
 * @param WP_REST_Request $request Pedido.
 * @return WP_REST_Response|WP_Error
 */
function igfs_rest_state( WP_REST_Request $request ) {
	$username = igfs_account( (string) $request['account'] );
	if ( '' === $username && '' !== (string) $request['account'] ) {
		return new WP_Error( 'igfs_account', 'Conta não configurada neste site.', array( 'status' => 404 ) );
	}

	$now = time();
	update_option( 'igfs_last_sync_at', $now, false );

	$accounts  = igfs_accounts();
	$last_post = '' !== $username ? (int) get_option( igfs_opt( 'igfs_last_post_at', $username ), 0 ) : 0;
	// Pede desde o dia da última publicação guardada (não da hora do pedido): se uma
	// execução falhar a meio, nada fica por importar. Os repetidos são ignorados.
	$since = $last_post ? gmdate( 'Y-m-d', $last_post ) : (string) ( $accounts[ $username ] ?? '' );
	// Data e hora exatas (ISO, UTC), 1 s depois da última publicação guardada: o actor normal do
	// Apify aceita-as e deixa de cobrar as publicações desse dia em cada execução. O n8n guarda as
	// publicações das mais antigas para as mais recentes, por isso uma execução que falhe a meio
	// continua a partir da última que ficou guardada. O intropix só aceita o dia: usa o $since.
	$since_at = $last_post ? gmdate( 'Y-m-d\TH:i:s\Z', $last_post + 1 ) : $since;

	// Publicações extra ainda não guardadas: as das definições (ex.: colaborações de outra conta),
	// só na conta principal, e as fixadas no perfil mais antigas do que "Importar desde".
	$extra = array();
	if ( '' !== $username ) {
		$wanted = array_key_first( $accounts ) === $username ? igfs_extra_urls() : array();
		foreach ( igfs_pinned( $username ) as $shortcode ) {
			$wanted[ $shortcode ] = 'https://www.instagram.com/p/' . $shortcode . '/';
		}
		foreach ( $wanted as $shortcode => $url ) {
			if ( ! igfs_find_post( $shortcode ) ) {
				$extra[] = $url;
			}
		}
	}

	return rest_ensure_response(
		array(
			'enabled'      => (bool) get_option( 'igfs_enabled' ) && '' !== $username && '' !== $since,
			'username'     => $username,
			'since'        => $since,
			'since_at'     => $since_at,
			'extra_urls'   => $extra,
			'last_post_at' => $last_post ? gmdate( 'c', $last_post ) : null,
			'last_sync_at' => gmdate( 'c', $now ),
		)
	);
}

/**
 * Cria ou atualiza uma publicação. Idempotente pelo shortcode do Instagram.
 *
 * @param WP_REST_Request $request Pedido.
 * @return WP_REST_Response|WP_Error
 */
function igfs_rest_save_post( WP_REST_Request $request ) {
	$shortcode = $request['shortcode'];
	$caption   = $request['caption'];
	$ts        = min( strtotime( $request['timestamp'] ), time() ); // Data no futuro ficaria "agendada".
	$title     = igfs_title_from_caption( $caption, $shortcode );

	$account = igfs_account( (string) $request['account'] );
	if ( '' === $account ) {
		return new WP_Error( 'igfs_account', 'Conta não configurada neste site.', array( 'status' => 400 ) );
	}

	// As extra não contam para a data da última publicação: não podem saltar publicações da conta.
	$bump    = ! $request['extra'];
	$post_id = igfs_find_post( $shortcode );

	if ( $post_id ) {
		// Publicações apagadas no WP (lixo) não voltam.
		if ( 'trash' === get_post_status( $post_id ) ) {
			return rest_ensure_response( array( 'status' => 'skipped', 'id' => $post_id ) );
		}
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_title'   => $title,
				'post_content' => $caption,
			)
		);
		update_post_meta( $post_id, '_igfs_type', $request['type'] );
		igfs_add_account( $post_id, $account ); // Publicação partilhada com outra conta do site.
		if ( count( (array) $request['images'] ) > 1 && ! get_post_meta( $post_id, '_igfs_images', true ) ) {
			igfs_save_gallery( $post_id, $request['images'], $shortcode, $title );
		}
		if ( $bump ) {
			igfs_bump_last_post( $ts, $account );
		}
		return rest_ensure_response( array( 'status' => 'updated', 'id' => $post_id ) );
	}

	$post_id = wp_insert_post(
		array(
			'post_type'     => IGFS_CPT,
			'post_status'   => 'publish',
			'post_title'    => $title,
			'post_content'  => $caption,
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
			'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) ),
			'meta_input'    => array(
				'_igfs_shortcode' => $shortcode,
				'_igfs_url'       => $request['url'],
				'_igfs_type'      => $request['type'],
				'_igfs_account'   => $account,
			),
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$image_id = igfs_sideload( $request['image_url'], $post_id, 'ig-' . $shortcode, $title );
	if ( is_wp_error( $image_id ) ) {
		// Sem imagem não há publicação: o n8n pára e a próxima execução tenta de novo.
		wp_delete_post( $post_id, true );
		return new WP_Error( 'igfs_image', $image_id->get_error_message(), array( 'status' => 502 ) );
	}
	set_post_thumbnail( $post_id, $image_id );
	igfs_save_gallery( $post_id, $request['images'], $shortcode, $title );

	if ( $bump ) {
		igfs_bump_last_post( $ts, $account );
	}

	do_action( 'litespeed_purge_all' );

	return rest_ensure_response( array( 'status' => 'created', 'id' => $post_id ) );
}

/**
 * ID da publicação com este shortcode do Instagram (incluindo as do lixo), ou 0.
 *
 * @param string $shortcode Shortcode do Instagram.
 * @return int
 */
function igfs_find_post( $shortcode ) {
	$ids = get_posts(
		array(
			'post_type'        => IGFS_CPT,
			'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
			'meta_key'         => '_igfs_shortcode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'       => $shortcode, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'fields'           => 'ids',
			'numberposts'      => 1,
			'suppress_filters' => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Publicações extra das definições, indexadas pelo shortcode. Só aceita links do Instagram.
 *
 * @param string|null $raw Texto a ler (por defeito, a opção guardada).
 * @return array<string,string>
 */
function igfs_extra_urls( $raw = null ) {
	$raw  = null === $raw ? (string) get_option( 'igfs_extra_urls', '' ) : $raw;
	$urls = array();
	foreach ( preg_split( '/\s+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
		if ( preg_match( '#^https://(?:www\.)?instagram\.com/(?:[A-Za-z0-9._]+/)?(?:p|reel)/([A-Za-z0-9_-]{5,40})#', $line, $m ) ) {
			$urls[ $m[1] ] = 'https://www.instagram.com/p/' . $m[1] . '/';
		}
	}
	return $urls;
}

/**
 * Guarda a data da publicação mais recente recebida (novas e já existentes).
 *
 * @param int    $ts      Timestamp da publicação.
 * @param string $account Conta.
 */
function igfs_bump_last_post( $ts, $account ) {
	$option = igfs_opt( 'igfs_last_post_at', $account );
	if ( $ts > (int) get_option( $option, 0 ) ) {
		update_option( $option, $ts, false );
	}
}

/**
 * Guarda os dados do perfil. A foto só é descarregada de 7 em 7 dias
 * (o URL do Instagram muda a cada pedido).
 *
 * @param WP_REST_Request $request Pedido.
 * @return WP_REST_Response|WP_Error
 */
function igfs_rest_save_profile( WP_REST_Request $request ) {
	$account = igfs_account( (string) $request['username'] );
	if ( '' === $account ) {
		return new WP_Error( 'igfs_account', 'Conta não configurada neste site.', array( 'status' => 400 ) );
	}
	// Erro do Instagram (conta inexistente, privada, com restrição de idade): fica registado
	// e aparece nas definições e no painel; o perfil guardado não é alterado.
	update_option(
		igfs_opt( 'igfs_status', $account ),
		array(
			'at'    => time(),
			'error' => (string) $request['error'],
		),
		false
	);
	if ( '' !== (string) $request['error'] ) {
		return rest_ensure_response( array( 'status' => 'error_saved' ) );
	}

	$option  = igfs_opt( 'igfs_profile', $account );
	$old     = (array) get_option( $option, array() );
	$profile = array(
		'username'    => $request['username'],
		'full_name'   => $request['full_name'],
		'followers'   => (int) $request['followers'],
		'posts_count' => (int) $request['posts_count'],
		'avatar_id'   => isset( $old['avatar_id'] ) ? (int) $old['avatar_id'] : 0,
		'avatar_at'   => isset( $old['avatar_at'] ) ? (int) $old['avatar_at'] : 0,
	);

	$stale = ! $profile['avatar_id'] || ! wp_get_attachment_url( $profile['avatar_id'] ) || $profile['avatar_at'] < time() - WEEK_IN_SECONDS;
	if ( $request['avatar_url'] && $stale ) {
		$avatar_id = igfs_sideload( $request['avatar_url'], 0, 'ig-avatar-' . $profile['username'], $profile['username'] );
		if ( ! is_wp_error( $avatar_id ) ) {
			if ( $profile['avatar_id'] ) {
				wp_delete_attachment( $profile['avatar_id'], true );
			}
			$profile['avatar_id'] = $avatar_id;
			$profile['avatar_at'] = time();
		}
	}

	update_option( $option, $profile, false );

	// Fixadas: a lista é substituída em cada execução (as que deixam de estar fixadas saem).
	if ( $request->has_param( 'pinned' ) ) {
		$pinned = array_values( array_unique( array_map( 'strval', (array) $request['pinned'] ) ) );
		if ( igfs_pinned( $account ) !== $pinned ) {
			update_option( igfs_opt( 'igfs_pinned', $account ), $pinned, false );
			do_action( 'litespeed_purge_all' );
		}
	}

	return rest_ensure_response( array( 'status' => 'saved' ) );
}

/**
 * Shortcodes das publicações fixadas no perfil de uma conta, pela ordem do Instagram.
 *
 * @param string $account Conta.
 * @return string[]
 */
function igfs_pinned( $account ) {
	return array_values( array_filter( (array) get_option( igfs_opt( 'igfs_pinned', $account ), array() ), 'is_string' ) );
}

/**
 * Título a partir da primeira linha da legenda.
 *
 * @param string $caption   Legenda.
 * @param string $shortcode Shortcode do Instagram (alternativa).
 * @return string
 */
function igfs_title_from_caption( $caption, $shortcode ) {
	$line = trim( strtok( $caption, "\n" ) );
	if ( '' === $line ) {
		return $shortcode;
	}
	return mb_strlen( $line ) > 80 ? rtrim( mb_substr( $line, 0, 79 ) ) . '…' : $line;
}

/**
 * Descarrega uma imagem da CDN do Instagram para a biblioteca de media.
 *
 * @param string $url     URL da imagem.
 * @param int    $post_id Publicação a que fica associada (0 = nenhuma).
 * @param string $name    Nome do ficheiro, sem extensão.
 * @param string $desc    Descrição/título do anexo.
 * @return int|WP_Error ID do anexo.
 */
function igfs_sideload( $url, $post_id, $name, $desc ) {
	$host    = (string) wp_parse_url( $url, PHP_URL_HOST );
	$allowed = false;
	foreach ( (array) apply_filters( 'igfs_image_hosts', array( 'cdninstagram.com', 'fbcdn.net' ) ) as $domain ) {
		if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
			$allowed = true;
		}
	}
	// Só imagens da CDN do Instagram: evita que a chave sirva para descarregar outra coisa.
	if ( ! $allowed || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
		return new WP_Error( 'igfs_host', 'Domínio da imagem não permitido: ' . $host );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$tmp = download_url( $url, 30 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}

	$exts = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);
	$mime = wp_get_image_mime( $tmp );
	if ( ! isset( $exts[ $mime ] ) ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'igfs_mime', 'O ficheiro descarregado não é uma imagem.' );
	}

	list( $tmp, $ext ) = igfs_optimize_image( $tmp, $exts[ $mime ] );

	// Só os tamanhos que a grelha e o admin usam (o tema regista mais de 10).
	add_filter( 'intermediate_image_sizes_advanced', 'igfs_needed_sizes' );
	add_filter( 'big_image_size_threshold', '__return_false' );
	$id = media_handle_sideload(
		array(
			'name'     => sanitize_file_name( $name ) . '.' . $ext,
			'tmp_name' => $tmp,
		),
		$post_id,
		$desc
	);
	remove_filter( 'intermediate_image_sizes_advanced', 'igfs_needed_sizes' );
	remove_filter( 'big_image_size_threshold', '__return_false' );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
	}
	return $id;
}

/**
 * Reduz a imagem (máx. 1080 px, a resolução do Instagram) e converte para WebP (ou JPEG
 * se o servidor não suportar WebP), qualidade 80. Se falhar, fica a imagem original.
 *
 * @param string $file Ficheiro temporário.
 * @param string $ext  Extensão original.
 * @return array{0:string,1:string} Ficheiro e extensão.
 */
function igfs_optimize_image( $file, $ext ) {
	$editor = wp_get_image_editor( $file );
	if ( is_wp_error( $editor ) ) {
		return array( $file, $ext );
	}
	$max = (int) apply_filters( 'igfs_image_max', igfs_image_setting( 'igfs_image_max' ) );
	$editor->resize( $max, $max, false ); // Não aumenta imagens mais pequenas.
	$editor->set_quality( (int) apply_filters( 'igfs_image_quality', igfs_image_setting( 'igfs_image_quality' ) ) );
	$webp  = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	$new   = $webp ? 'webp' : 'jpg';
	$saved = $editor->save( $file . '-igfs.' . $new, $webp ? 'image/webp' : 'image/jpeg' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
		return array( $file, $ext );
	}
	wp_delete_file( $file );
	return array( $saved['path'], $new );
}

/**
 * Tamanho máximo e qualidade das imagens (definições), dentro de limites seguros.
 *
 * @param string     $option igfs_image_max ou igfs_image_quality.
 * @param mixed|null $value  Valor a validar (por defeito, o guardado).
 * @return int
 */
function igfs_image_setting( $option, $value = null ) {
	$limits = array(
		'igfs_image_max'     => array( 1080, 480, 2160 ),
		'igfs_image_quality' => array( 80, 50, 95 ),
	);
	list( $default, $min, $max ) = $limits[ $option ];
	$value = null === $value ? get_option( $option, $default ) : $value;
	return min( max( (int) $value ? (int) $value : $default, $min ), $max );
}

/**
 * Tamanhos gerados nas imagens do feed.
 *
 * @param array $sizes Tamanhos registados.
 * @return array
 */
function igfs_needed_sizes( $sizes ) {
	return array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium_large' ) ) );
}

/**
 * Descarrega as imagens extra de um carrossel (a 1.ª é a capa, já guardada).
 *
 * @param int    $post_id   Publicação.
 * @param array  $urls      URLs das imagens do carrossel.
 * @param string $shortcode Shortcode do Instagram.
 * @param string $title     Título.
 */
function igfs_save_gallery( $post_id, $urls, $shortcode, $title ) {
	$ids = array();
	foreach ( array_slice( array_values( (array) $urls ), 1, 9 ) as $i => $url ) {
		$id = igfs_sideload( (string) $url, $post_id, 'ig-' . $shortcode . '-' . ( $i + 2 ), $title );
		if ( ! is_wp_error( $id ) ) { // Uma imagem extra que falhe não impede a publicação.
			$ids[] = (int) $id;
		}
	}
	if ( $ids ) {
		update_post_meta( $post_id, '_igfs_images', $ids );
	}
}

/* -------------------------------------------------------------------------
 * Grelha: [igfs_feed layout="cards|highlight" num="8" cols="4" title="" button=""]
 * ---------------------------------------------------------------------- */

/**
 * Regista o CSS (só é pedido quando o shortcode é usado).
 */
function igfs_register_assets() {
	// Versão pela data do ficheiro: o browser recebe sempre o CSS atualizado.
	wp_register_style( 'igfs-feed', plugins_url( 'assets/feed.css', __FILE__ ), array(), (string) filemtime( __DIR__ . '/assets/feed.css' ) );
	wp_register_script(
		'igfs-lightbox',
		plugins_url( 'assets/lightbox.js', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/assets/lightbox.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	// Swiper (MIT) vai no plugin, sem CDN: só é pedido quando o shortcode usa slider="1" e o site não tem o seu.
	// O CSS base do Swiper está no feed.css (só as regras que o slider usa).
	wp_register_script( 'igfs-swiper', plugins_url( 'assets/swiper/swiper-bundle.min.js', __FILE__ ), array(), '11.2.10', array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_register_script(
		'igfs-slider',
		plugins_url( 'assets/slider.js', __FILE__ ),
		array( 'igfs-swiper' ),
		(string) filemtime( __DIR__ . '/assets/slider.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'igfs_register_assets' );

/**
 * Legenda em texto simples: algumas chegam (ou foram editadas) com HTML, que a lightbox mostrava como texto.
 *
 * @param string $content Conteúdo da publicação.
 * @return string
 */
function igfs_caption_text( $content ) {
	$content = preg_replace( '#<br\s*/?>|</p>#i', "\n", (string) $content );
	$content = str_replace( "\r", '', wp_strip_all_tags( $content ) );
	// Bases de dados utf8 (sem mb4) guardam os emojis como &#x…; — volta a convertê-los.
	return trim( preg_replace( "/\n{3,}/", "\n\n", html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/**
 * Traduz um texto para a língua da página.
 *
 * - WPML e Polylang (API de strings do WPML, que o Polylang também implementa): só textos com $name, como as
 *   legendas. Ficam registados em "Tradução de strings", no grupo ig-feed-sync, na primeira vez que aparecem.
 * - TranslatePress: os dados da lightbox vão num <template data-no-translation>, porque o TranslatePress
 *   traduzia o JSON inteiro como uma só frase e a tradução automática estragava-o (aspas e escapes). Aqui
 *   cada linha é traduzida à parte, como um parágrafo, e o dicionário guarda frases normais, revistas no
 *   editor do TranslatePress.
 *
 * @param string $text Texto simples (pode ter várias linhas).
 * @param string $name Nome da string no WPML/Polylang (único). Vazio = não regista.
 * @return string
 */
function igfs_translate( $text, $name = '' ) {
	global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
	// Strings do gettext vêm com as marcas do TranslatePress (#!trpst#…#!trpen#), que estragavam o JSON.
	$text = preg_replace( '/#!trpst#.*?#!trpen#/s', '', (string) $text );
	if ( '' === trim( (string) $text ) ) {
		return $text;
	}
	if ( '' !== $name && has_filter( 'wpml_translate_single_string' ) ) {
		do_action( 'wpml_register_single_string', 'ig-feed-sync', $name, $text );
		return (string) apply_filters( 'wpml_translate_single_string', $text, 'ig-feed-sync', $name );
	}
	if ( ! function_exists( 'trp_translate' ) || empty( $TRP_LANGUAGE ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		return $text;
	}
	$settings = (array) get_option( 'trp_settings', array() );
	if ( empty( $settings['default-language'] ) || $settings['default-language'] === $TRP_LANGUAGE ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		return $text;
	}
	$lines = explode( "\n", (string) $text );
	$html  = '';
	foreach ( $lines as $i => $line ) {
		if ( '' !== trim( $line ) ) {
			$html .= '<p data-igfs-l="' . $i . '">' . esc_html( $line ) . '</p>';
		}
	}
	$out = trp_translate( $html, null, false );
	if ( ! preg_match_all( '#<p data-igfs-l="(\d+)"[^>]*>(.*?)</p>#s', (string) $out, $m, PREG_SET_ORDER ) ) {
		return $text;
	}
	foreach ( $m as $p ) {
		$lines[ (int) $p[1] ] = html_entity_decode( wp_strip_all_tags( $p[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	return implode( "\n", $lines );
}

/**
 * Shortcode da grelha.
 *
 * @param array|string $atts Atributos.
 * @return string
 */
function igfs_feed_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'layout' => 'cards',
			'num'    => 8,
			'cols'   => 4,
			'title'    => '',
			'button'   => null, // null = texto das definições; button="" esconde o botão.
			'featured' => '',
			'ratio'    => '',
			'width'    => '',
			'bg'        => '', // Cor de fundo dos cartões (hex), ex.: bg="#f5f1ec".
			'btn_bg'    => '', // Cor de fundo do botão (hex); vazio = definições.
			'btn_color' => '', // Cor do texto do botão (hex); vazio = definições.
			'account'  => '',
			'lightbox' => null, // null = definição do plugin; lightbox="1" ou "0" sobrepõe.
			'header'   => null, // null = definição do plugin; header="1" ou "0" sobrepõe.
			'slider'   => '0', // slider="1": publicações numa linha com setas (Swiper); cols = quantas se veem no computador.
		),
		$atts,
		'igfs_feed'
	);

	$layout = in_array( $atts['layout'], array( 'cards', 'highlight' ), true ) ? $atts['layout'] : 'cards';
	$cols   = min( max( absint( $atts['cols'] ), 1 ), 6 );
	// Destaque (1.ª publicação em 2x2) e proporção das imagens: por defeito, como no layout.
	$featured = '' === $atts['featured'] ? 'highlight' === $layout : (bool) $atts['featured'];
	$tall     = 'tall' === $atts['featured']; // 1 coluna x 2 linhas em vez de 2x2.
	$slider   = '1' === (string) $atts['slider'];
	if ( $slider ) {
		$featured = false; // O destaque não cabe numa linha de slides.
		$tall     = false;
	}
	$ratio    = '' === $atts['ratio'] ? '1' : $atts['ratio'];
	if ( ! preg_match( '#^(auto|\d+(\.\d+)?(/\d+(\.\d+)?)?)$#', $ratio ) ) {
		$ratio = '1';
	}

	$account = igfs_account( ltrim( (string) $atts['account'], '@' ) );
	if ( '' === $account ) {
		return '';
	}
	$is_main    = array_key_first( igfs_accounts() ) === $account; // Desde a 1.11 ficava indefinida (aviso de PHP e sem a foto das definições).
	$meta_query = igfs_account_meta_query( $account );

	$num = min( max( absint( $atts['num'] ), 1 ), 50 );

	// Como no perfil do Instagram: primeiro as fixadas (pela ordem do Instagram), depois por data.
	$pinned_ids = array();
	foreach ( igfs_pinned( $account ) as $shortcode ) {
		$id = igfs_find_post( $shortcode );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			$pinned_ids[] = $id;
		}
	}
	$pinned_ids = array_slice( $pinned_ids, 0, $num );
	$rest_ids   = count( $pinned_ids ) < $num ? get_posts(
		array(
			'post_type'        => IGFS_CPT,
			'post_status'      => 'publish',
			'meta_query'       => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'post__not_in'     => $pinned_ids, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'posts_per_page'   => $num - count( $pinned_ids ),
			'fields'           => 'ids',
			'suppress_filters' => false,
		)
	) : array();
	$ids = array_merge( $pinned_ids, array_map( 'intval', $rest_ids ) );
	if ( ! $ids ) {
		return '';
	}

	$query = new WP_Query(
		array(
			'post_type'              => IGFS_CPT,
			'post_status'            => 'publish',
			'post__in'               => $ids,
			'orderby'                => 'post__in',
			'posts_per_page'         => count( $ids ),
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	if ( ! $query->have_posts() ) {
		return '';
	}

	wp_enqueue_style( 'igfs-feed' );
	if ( $slider ) {
		// Se o site já regista o Swiper (Elementor e muitos temas usam o nome 'swiper'), usa esse e não carrega outro.
		$swiper = (string) apply_filters( 'igfs_swiper_handle', wp_script_is( 'swiper', 'registered' ) ? 'swiper' : 'igfs-swiper' );
		if ( ! wp_script_is( $swiper, 'registered' ) ) {
			$swiper = 'igfs-swiper';
		}
		$dep = wp_scripts()->query( 'igfs-slider' );
		if ( $dep ) { // Falso se o shortcode correr antes do wp_enqueue_scripts.
			$dep->deps = array( $swiper );
			wp_enqueue_script( 'igfs-slider' );
		}
	}
	$lightbox = null === $atts['lightbox'] ? (bool) get_option( 'igfs_lightbox', 1 ) : '0' !== (string) $atts['lightbox'];
	if ( $lightbox ) {
		wp_enqueue_script( 'igfs-lightbox' );
	}
	$items = array(); // Dados de cada publicação para a lightbox.
	// Cabeçalho (foto e nome da conta).
	$header = null === $atts['header'] ? (bool) get_option( 'igfs_header', 1 ) : '0' !== (string) $atts['header'];

	$profile  = (array) get_option( igfs_opt( 'igfs_profile', $account ), array() );
	$username = ! empty( $profile['username'] ) ? $profile['username'] : $account;
	$title    = '' !== $atts['title'] ? $atts['title'] : '@' . $username;
	$avatar   = $is_main ? (int) get_option( 'igfs_avatar_id', 0 ) : 0; // A imagem escolhida nas definições é da principal.
	if ( ! $avatar && ! empty( $profile['avatar_id'] ) ) {
		$avatar = (int) $profile['avatar_id'];
	}
	$prof_url = 'https://www.instagram.com/' . rawurlencode( $username ) . '/';
	$icons    = array(
		'Sidecar' => '<svg class="igfs__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h11a3 3 0 0 1 3 3v11h-2V6a1 1 0 0 0-1-1H7z"/><path d="M5 7h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zm0 2v10h10V9z"/></svg>',
		'Video'   => '<svg class="igfs__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15L19.5 12z"/></svg>',
	);

	// Botão: texto e aspeto das definições (o atributo button do shortcode sobrepõe o texto).
	$btn_text  = null === $atts['button'] ? (string) get_option( 'igfs_btn_text', '' ) : (string) $atts['button'];
	$btn_vars  = '';
	$btn_class = '';
	// Os atributos btn_bg e btn_color do shortcode sobrepõem as cores das definições.
	foreach ( array( 'igfs_btn_bg' => '--igfs-accent', 'igfs_btn_color' => '--igfs-accent-text' ) as $opt => $var ) {
		$attr  = substr( $opt, 5 ); // igfs_btn_bg -> btn_bg.
		$color = sanitize_hex_color( (string) $atts[ $attr ] ) ?: sanitize_hex_color( (string) get_option( $opt, '' ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
		$btn_vars .= $color ? ';' . $var . ':' . $color : '';
	}
	$bg         = sanitize_hex_color( (string) $atts['bg'] );
	$btn_vars  .= $bg ? ';--igfs-card:' . $bg : '';
	$btn_vars  .= ';--igfs-btn-radius:' . absint( get_option( 'igfs_btn_radius', 0 ) ) . 'px';
	$btn_class .= 'outline' === get_option( 'igfs_btn_style' ) ? ' igfs--btn-outline' : '';
	$btn_class .= get_option( 'igfs_btn_upper' ) ? ' igfs--btn-upper' : '';

	ob_start();
	?>
	<div class="igfs igfs--<?php echo esc_attr( $layout ); ?><?php echo $featured ? ' igfs--featured' : ''; ?><?php echo $tall ? ' igfs--featured-tall' : ''; ?><?php echo esc_attr( $btn_class ); ?>" style="--igfs-cols:<?php echo esc_attr( $cols ); ?>;--igfs-ratio:<?php echo esc_attr( $ratio ); ?>;--igfs-rest:<?php echo esc_attr( max( $cols - 1, 1 ) ); ?><?php echo absint( $atts['width'] ) ? ';--igfs-max-width:' . absint( $atts['width'] ) . 'px' : ''; ?><?php echo esc_attr( $btn_vars ); ?>">
		<?php if ( $header ) : ?>
		<a class="igfs__header" href="<?php echo esc_url( $prof_url ); ?>" target="_blank" rel="noopener">
			<?php if ( $avatar ) : ?>
				<?php echo wp_get_attachment_image( $avatar, 'thumbnail', false, array( 'class' => 'igfs__avatar', 'alt' => '', 'loading' => 'lazy' ) ); ?>
			<?php else : ?>
				<span class="igfs__avatar igfs__avatar--icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10zm0 8.2a3.2 3.2 0 1 1 0-6.4 3.2 3.2 0 0 1 0 6.4zM17.3 5.5a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4zM12 2c-2.7 0-3 0-4.1.1C4.3 2.2 2.2 4.3 2.1 7.9 2 9 2 9.3 2 12s0 3 .1 4.1c.1 3.6 2.2 5.7 5.8 5.8 1.1.1 1.4.1 4.1.1s3 0 4.1-.1c3.6-.1 5.7-2.2 5.8-5.8.1-1.1.1-1.4.1-4.1s0-3-.1-4.1c-.1-3.6-2.2-5.7-5.8-5.8C15 2 14.7 2 12 2zm0 1.8c2.7 0 3 0 4 .1 2.6.1 3.9 1.4 4 4 .1 1 .1 1.4.1 4.1s0 3-.1 4c-.1 2.6-1.4 3.9-4 4-1 .1-1.3.1-4 .1s-3 0-4-.1c-2.6-.1-3.9-1.4-4-4-.1-1-.1-1.4-.1-4s0-3 .1-4c.1-2.6 1.4-3.9 4-4 1-.1 1.3-.1 4-.1z"/></svg></span>
			<?php endif; ?>
			<?php if ( 'cards' === $layout ) : ?>
				<span class="igfs__name" data-no-translation><?php echo esc_html( $username ); ?></span>
				<?php if ( ! empty( $profile['posts_count'] ) ) : ?>
					<span class="igfs__stat"><?php echo esc_html( sprintf( /* translators: %s: number of posts */ _n( '%s post', '%s posts', (int) $profile['posts_count'], 'ig-feed-sync' ), number_format_i18n( $profile['posts_count'] ) ) ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $profile['followers'] ) ) : ?>
					<span class="igfs__stat"><?php echo esc_html( sprintf( /* translators: %s: number of followers */ _n( '%s follower', '%s followers', (int) $profile['followers'], 'ig-feed-sync' ), number_format_i18n( $profile['followers'] ) ) ); ?></span>
				<?php endif; ?>
			<?php else : ?>
				<span class="igfs__name" data-no-translation><?php echo esc_html( $title ); ?></span>
			<?php endif; ?>
		</a>
		<?php endif; ?>
		<?php if ( $slider ) : ?>
		<div class="igfs__slider">
			<div class="swiper" data-igfs-cols="<?php echo esc_attr( $cols ); ?>">
		<?php endif; ?>
		<ul class="igfs__grid<?php echo $slider ? ' swiper-wrapper' : ''; ?>" data-no-translation>
			<?php
			while ( $query->have_posts() ) :
				$query->the_post();
				$type    = (string) get_post_meta( get_the_ID(), '_igfs_type', true );
				$caption = igfs_translate( igfs_caption_text( get_the_content() ), 'caption ' . get_the_ID() );
				if ( $lightbox ) {
					$slides = array();
					foreach ( array_merge( array( (int) get_post_thumbnail_id() ), array_map( 'intval', (array) get_post_meta( get_the_ID(), '_igfs_images', true ) ) ) as $att ) {
						$src = $att ? wp_get_attachment_image_src( $att, 'large' ) : false; // 'large' não existe nas novas: devolve a original (1080 px).
						if ( $src ) {
							$slides[] = array( $src[0], (int) $src[1], (int) $src[2] );
						}
					}
					$items[] = array(
						'url'     => (string) get_post_meta( get_the_ID(), '_igfs_url', true ),
						'sc'      => (string) get_post_meta( get_the_ID(), '_igfs_shortcode', true ),
						'type'    => $type,
						'caption' => $caption,
						'date'    => get_the_date(),
						'slides'  => $slides,
					);
				}
				?>
				<li class="igfs__item<?php echo $slider ? ' swiper-slide' : ''; ?>">
					<?php if ( 'cards' === $layout ) : ?>
						<div class="igfs__meta">
							<?php // Só a data: a foto e o nome já estão no cabeçalho da secção. ?>
							<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'M j' ) ); ?></time>
						</div>
					<?php endif; ?>
					<a class="igfs__media" href="<?php echo esc_url( get_post_meta( get_the_ID(), '_igfs_url', true ) ); ?>" target="_blank" rel="noopener"<?php echo $lightbox ? ' data-igfs-i="' . esc_attr( count( $items ) - 1 ) . '"' : ''; ?>>
						<?php
						echo get_the_post_thumbnail(
							null,
							'medium_large',
							array(
								'alt'     => wp_trim_words( $caption, 20 ),
								'loading' => 'lazy',
								'sizes'   => '(max-width: 767px) ' . ( $slider ? '100vw' : '50vw' ) . ', ' . round( 100 / $cols ) . 'vw',
							)
						);
						echo isset( $icons[ $type ] ) ? $icons[ $type ] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG fixo.
						?>
					</a>
				</li>
			<?php endwhile; ?>
		</ul>
		<?php if ( $slider ) : ?>
			</div>
			<button type="button" class="igfs__arrow igfs__arrow--prev" aria-label="<?php echo esc_attr( igfs_translate( __( 'Previous post', 'ig-feed-sync' ) ) ); ?>"></button>
			<button type="button" class="igfs__arrow igfs__arrow--next" aria-label="<?php echo esc_attr( igfs_translate( __( 'Next post', 'ig-feed-sync' ) ) ); ?>"></button>
			<div class="igfs__dots"></div>
		</div>
		<?php endif; ?>
		<?php if ( $lightbox ) : ?>
			<?php // <template> e não <script>: bloqueadores de cookies (ex.: Complianz) reescrevem scripts que mencionam o Instagram e estragavam o JSON. ?>
			<?php // data-no-translation: o tradutor (TranslatePress) estragava o JSON; as legendas já vêm traduzidas por igfs_translate(). ?>
			<template class="igfs-data" data-no-translation>
			<?php
			echo wp_json_encode(
				array(
					'user'   => $username,
					'avatar' => $avatar ? (string) wp_get_attachment_image_url( $avatar, 'thumbnail' ) : '',
					'items'  => $items,
					'linkPhotos' => (bool) get_option( 'igfs_lb_link_photos', 0 ),
					'i18n'   => array(
						'close'   => igfs_translate( __( 'Close', 'ig-feed-sync' ) ),
						'prev'    => igfs_translate( __( 'Previous post', 'ig-feed-sync' ) ),
						'next'    => igfs_translate( __( 'Next post', 'ig-feed-sync' ) ),
						'slide'   => igfs_translate( __( 'Image', 'ig-feed-sync' ) ),
						'open'    => igfs_translate( __( 'View on Instagram', 'ig-feed-sync' ) ),
						'consent' => igfs_translate( __( 'To watch the video here, accept the marketing cookies.', 'ig-feed-sync' ) ),
						'video'   => igfs_translate( __( 'If the video does not open, watch it on Instagram.', 'ig-feed-sync' ) ),
						'label'   => igfs_translate( __( 'Instagram post', 'ig-feed-sync' ) ),
						'post'    => igfs_translate( __( 'Post', 'ig-feed-sync' ) ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
			);
			?>
			</template>
		<?php endif; ?>
		<?php if ( '' !== $btn_text ) : ?>
			<a class="igfs__button" href="<?php echo esc_url( $prof_url ); ?>" target="_blank" rel="noopener" data-no-translation><?php echo esc_html( igfs_translate( $btn_text ) ); ?></a>
		<?php endif; ?>
	</div>
	<?php
	wp_reset_postdata();
	return ob_get_clean();
}
add_shortcode( 'igfs_feed', 'igfs_feed_shortcode' );

/* -------------------------------------------------------------------------
 * Definições (Definições > IG Feed Sync)
 * ---------------------------------------------------------------------- */

/**
 * Regista as opções.
 */
function igfs_register_settings() {
	register_setting( 'igfs', 'igfs_username', array( 'sanitize_callback' => 'igfs_sanitize_username' ) );
	register_setting( 'igfs', 'igfs_start_date', array( 'sanitize_callback' => 'igfs_sanitize_date' ) );
	register_setting(
		'igfs',
		'igfs_other_accounts',
		array(
			'sanitize_callback' => function ( $value ) {
				$lines = array();
				foreach ( igfs_parse_accounts( (string) $value ) as $name => $date ) {
					$lines[] = $name . ' ' . $date;
				}
				return implode( "\n", $lines );
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_extra_urls',
		array(
			'sanitize_callback' => function ( $value ) {
				return implode( "\n", igfs_extra_urls( (string) $value ) );
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_avatar_id',
		array(
			'sanitize_callback' => function ( $value ) {
				$value = absint( $value );
				return $value && wp_attachment_is_image( $value ) ? $value : 0;
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_lb_link_photos',
		array(
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_header',
		array(
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_lightbox',
		array(
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
	foreach ( array( 'igfs_image_max', 'igfs_image_quality' ) as $image_option ) {
		register_setting(
			'igfs',
			$image_option,
			array(
				'sanitize_callback' => function ( $value ) use ( $image_option ) {
					return igfs_image_setting( $image_option, $value );
				},
			)
		);
	}
	register_setting( 'igfs', 'igfs_btn_text', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'igfs', 'igfs_btn_bg', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'igfs', 'igfs_btn_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'igfs', 'igfs_btn_radius', array( 'sanitize_callback' => 'absint' ) );
	register_setting(
		'igfs',
		'igfs_btn_style',
		array(
			'sanitize_callback' => function ( $value ) {
				return 'outline' === $value ? 'outline' : 'fill';
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_btn_upper',
		array(
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
	register_setting(
		'igfs',
		'igfs_enabled',
		array(
			'sanitize_callback' => function ( $value ) {
				return $value ? 1 : 0;
			},
		)
	);
}
add_action( 'admin_init', 'igfs_register_settings' );

/**
 * Data "Importar desde" alterada: a próxima execução volta a pedir a partir dela.
 * As publicações já guardadas são reconhecidas pelo shortcode e não se duplicam.
 */
function igfs_start_date_changed() {
	delete_option( 'igfs_last_post_at' );
}
add_action( 'update_option_igfs_start_date', 'igfs_start_date_changed' );

/**
 * Conta principal alterada: a data e o perfil eram da conta antiga.
 * A foto antiga é apagada e a próxima execução importa a conta nova desde a data inicial.
 */
function igfs_username_changed() {
	$profile = (array) get_option( 'igfs_profile', array() );
	if ( ! empty( $profile['avatar_id'] ) ) {
		wp_delete_attachment( (int) $profile['avatar_id'], true );
	}
	delete_option( 'igfs_profile' );
	delete_option( 'igfs_last_post_at' );
	delete_option( 'igfs_status' );
	delete_option( 'igfs_pinned' );
}
add_action( 'update_option_igfs_username', 'igfs_username_changed' );

/**
 * Outras contas: quando a data de uma conta muda, a próxima execução volta a pedir a partir dela.
 *
 * @param string $old Valor antigo.
 * @param string $new Valor novo.
 */
function igfs_other_accounts_changed( $old, $new ) {
	$before = igfs_parse_accounts( (string) $old );
	foreach ( igfs_parse_accounts( (string) $new ) as $name => $date ) {
		if ( ( $before[ $name ] ?? '' ) !== $date ) {
			delete_option( igfs_opt( 'igfs_last_post_at', $name ) );
		}
	}
}
add_action( 'update_option_igfs_other_accounts', 'igfs_other_accounts_changed', 10, 2 );

/**
 * Nome de utilizador do Instagram, sem @.
 *
 * @param string $value Valor.
 * @return string
 */
function igfs_sanitize_username( $value ) {
	$value = ltrim( trim( (string) $value ), '@' );
	return preg_match( '/^[A-Za-z0-9._]{1,30}$/', $value ) ? $value : '';
}

/**
 * Data no formato AAAA-MM-DD.
 *
 * @param string $value Valor.
 * @return string
 */
function igfs_sanitize_date( $value ) {
	$value = (string) $value;
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
}

/**
 * Seletor da biblioteca de media na página de definições.
 *
 * @param string $hook Página atual do admin.
 */
function igfs_admin_assets( $hook ) {
	if ( 'settings_page_igfs' !== $hook ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );
	wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".igfs-color").wpColorPicker();});' );
	wp_register_script( 'igfs-admin', false, array( 'media-editor' ), IGFS_VERSION, true );
	wp_enqueue_script( 'igfs-admin' );
	wp_add_inline_script(
		'igfs-admin',
		"document.addEventListener('click',function(e){var b=e.target.closest('[data-igfs-avatar]');if(!b){return;}e.preventDefault();var input=document.getElementById('igfs_avatar_id'),prev=document.getElementById('igfs-avatar-preview');if('remove'===b.dataset.igfsAvatar){input.value='';prev.textContent='';return;}var frame=wp.media({title:b.textContent,library:{type:'image'},multiple:false});frame.on('select',function(){var a=frame.state().get('selection').first().toJSON(),img=document.createElement('img');input.value=a.id;img.src=(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail:a).url;img.width=80;img.height=80;img.style.cssText='border-radius:50%;object-fit:cover';prev.textContent='';prev.appendChild(img);});frame.open();});"
	);
}
add_action( 'admin_enqueue_scripts', 'igfs_admin_assets' );

/**
 * Aviso no painel quando o Instagram devolveu um erro para uma conta.
 */
function igfs_admin_notices() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	foreach ( array_keys( igfs_accounts() ) as $name ) {
		$status = (array) get_option( igfs_opt( 'igfs_status', $name ), array() );
		if ( empty( $status['error'] ) ) {
			continue;
		}
		printf(
			'<div class="notice notice-error"><p><strong>IG Feed Sync:</strong> %1$s <code>%2$s</code>: %3$s <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'Instagram did not return the posts for the account', 'ig-feed-sync' ),
			esc_html( $name ),
			esc_html( $status['error'] ),
			esc_url( admin_url( 'options-general.php?page=igfs' ) ),
			esc_html__( 'View settings', 'ig-feed-sync' )
		);
	}
}
add_action( 'admin_notices', 'igfs_admin_notices' );

/**
 * Menu.
 */
function igfs_admin_menu() {
	add_options_page( 'IG Feed Sync', 'IG Feed Sync', 'manage_options', 'igfs', 'igfs_settings_page' );
}
add_action( 'admin_menu', 'igfs_admin_menu' );

/**
 * Gera uma chave nova (a antiga deixa de funcionar).
 */
function igfs_regenerate_key() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'ig-feed-sync' ) );
	}
	check_admin_referer( 'igfs_regenerate_key' );
	update_option( 'igfs_key', wp_generate_password( 48, false ), false );
	wp_safe_redirect( admin_url( 'options-general.php?page=igfs&key=new' ) );
	exit;
}
add_action( 'admin_post_igfs_regenerate_key', 'igfs_regenerate_key' );

/**
 * Página de definições.
 */
function igfs_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$fmt       = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$last_sync = (int) get_option( 'igfs_last_sync_at', 0 );
	$count     = wp_count_posts( IGFS_CPT );
	?>
	<div class="wrap">
		<h1>IG Feed Sync</h1>
		<?php if ( isset( $_GET['key'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'New key generated. Update the key in the n8n Clientes list.', 'ig-feed-sync' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'igfs' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="igfs_username"><?php esc_html_e( 'Instagram account', 'ig-feed-sync' ); ?></label></th>
					<td><input name="igfs_username" id="igfs_username" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'igfs_username', '' ) ); ?>" placeholder="nomedaconta"></td>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_start_date"><?php esc_html_e( 'Import since', 'ig-feed-sync' ); ?></label></th>
					<td><input name="igfs_start_date" id="igfs_start_date" type="date" value="<?php echo esc_attr( get_option( 'igfs_start_date', '' ) ); ?>">
					<p class="description"><?php esc_html_e( 'When you change this date, the next n8n run requests posts from that date again (without duplicating existing ones). After that, requests start on the day of the last saved post.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_other_accounts"><?php esc_html_e( 'Other accounts', 'ig-feed-sync' ); ?></label></th>
					<td><textarea name="igfs_other_accounts" id="igfs_other_accounts" rows="3" class="large-text code" placeholder="<?php esc_attr_e( 'otheraccount', 'ig-feed-sync' ); ?> 2026-06-01"><?php echo esc_textarea( get_option( 'igfs_other_accounts', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Optional. One account per line: the name and the start date (YYYY-MM-DD). Each account has its own grid: [igfs_feed account="otheraccount"]. In n8n, add one line per account to the Clientes list, with account.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_extra_urls"><?php esc_html_e( 'Extra posts', 'ig-feed-sync' ); ?></label></th>
					<td><textarea name="igfs_extra_urls" id="igfs_extra_urls" rows="4" class="large-text code" placeholder="https://www.instagram.com/p/..."><?php echo esc_textarea( get_option( 'igfs_extra_urls', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One link per line. For collaborations that belong to another account and so are not included in the normal request. They are imported on the next n8n run.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Header', 'ig-feed-sync' ); ?></th>
					<td><label><input name="igfs_header" type="checkbox" value="1" <?php checked( get_option( 'igfs_header', 1 ) ); ?>> <?php esc_html_e( 'Show the account photo and name above the grid', 'ig-feed-sync' ); ?></label>
					<p class="description"><?php esc_html_e( 'In the shortcode, header="1" or header="0" changes only that grid.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Profile image', 'ig-feed-sync' ); ?></th>
					<td>
						<?php $avatar_id = (int) get_option( 'igfs_avatar_id', 0 ); ?>
						<input type="hidden" name="igfs_avatar_id" id="igfs_avatar_id" value="<?php echo esc_attr( $avatar_id ? $avatar_id : '' ); ?>">
						<span id="igfs-avatar-preview"><?php echo $avatar_id ? wp_get_attachment_image( $avatar_id, array( 80, 80 ), false, array( 'style' => 'border-radius:50%;object-fit:cover' ) ) : ''; ?></span>
						<p>
							<button type="button" class="button" data-igfs-avatar="choose"><?php esc_html_e( 'Choose image', 'ig-feed-sync' ); ?></button>
							<button type="button" class="button-link" data-igfs-avatar="remove"><?php esc_html_e( 'Remove', 'ig-feed-sync' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'Replaces the photo that comes from Instagram. Empty = use the Instagram photo.', 'ig-feed-sync' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row" colspan="2"><h2 style="margin:0"><?php esc_html_e( 'Images', 'ig-feed-sync' ); ?></h2></th>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Lightbox', 'ig-feed-sync' ); ?></th>
					<td><label><input name="igfs_lightbox" type="checkbox" value="1" <?php checked( get_option( 'igfs_lightbox', 1 ) ); ?>> <?php esc_html_e( 'Open posts in a window on the site', 'ig-feed-sync' ); ?></label>
					<p class="description"><?php esc_html_e( 'When off, each post opens on Instagram in a new tab. In the shortcode, lightbox="1" or lightbox="0" changes only that grid.', 'ig-feed-sync' ); ?></p>
					<label><input name="igfs_lb_link_photos" type="checkbox" value="1" <?php checked( get_option( 'igfs_lb_link_photos', 0 ) ); ?>> <?php esc_html_e( 'Also show the "View on Instagram" button on photos (it always appears on videos)', 'ig-feed-sync' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_image_max"><?php esc_html_e( 'Maximum size', 'ig-feed-sync' ); ?></label></th>
					<td><input name="igfs_image_max" id="igfs_image_max" type="number" min="480" max="2160" step="10" class="small-text" value="<?php echo esc_attr( igfs_image_setting( 'igfs_image_max' ) ); ?>"> px
					<p class="description"><?php esc_html_e( 'Longest side of saved images (480 to 2160). 1080 is the Instagram resolution: above that the image gains no quality, only weight.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_image_quality"><?php esc_html_e( 'Quality', 'ig-feed-sync' ); ?></label></th>
					<td><input name="igfs_image_quality" id="igfs_image_quality" type="number" min="50" max="95" class="small-text" value="<?php echo esc_attr( igfs_image_setting( 'igfs_image_quality' ) ); ?>">
					<p class="description"><?php esc_html_e( 'WebP compression from 50 to 95 (80 recommended). Higher = sharper and heavier images. Applies to images imported from now on.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row" colspan="2"><h2 style="margin:0"><?php esc_html_e( '"View on Instagram" button', 'ig-feed-sync' ); ?></h2></th>
				</tr>
				<tr>
					<th scope="row"><label for="igfs_btn_text"><?php esc_html_e( 'Text', 'ig-feed-sync' ); ?></label></th>
					<td><input name="igfs_btn_text" id="igfs_btn_text" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'igfs_btn_text', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Follow us on Instagram', 'ig-feed-sync' ); ?>">
					<p class="description"><?php esc_html_e( 'Appears below every grid and links to the account profile. Empty = no button. In the shortcode, button="..." changes the text and button="" hides the button.', 'ig-feed-sync' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Colors', 'ig-feed-sync' ); ?></th>
					<td>
						<label for="igfs_btn_bg"><?php esc_html_e( 'Background', 'ig-feed-sync' ); ?></label><br><input id="igfs_btn_bg" name="igfs_btn_bg" type="text" class="igfs-color" value="<?php echo esc_attr( get_option( 'igfs_btn_bg', '#111111' ) ); ?>" data-default-color="#111111"><br>
						<label for="igfs_btn_color"><?php esc_html_e( 'Text', 'ig-feed-sync' ); ?></label><br><input id="igfs_btn_color" name="igfs_btn_color" type="text" class="igfs-color" value="<?php echo esc_attr( get_option( 'igfs_btn_color', '#ffffff' ) ); ?>" data-default-color="#ffffff">
						<p class="description"><?php esc_html_e( 'The background color is also used for the header icon in the highlight layout.', 'ig-feed-sync' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Style', 'ig-feed-sync' ); ?></th>
					<td>
						<label><input type="radio" name="igfs_btn_style" value="fill" <?php checked( 'outline' !== get_option( 'igfs_btn_style' ) ); ?>> <?php esc_html_e( 'Filled', 'ig-feed-sync' ); ?></label>&nbsp;&nbsp;
						<label><input type="radio" name="igfs_btn_style" value="outline" <?php checked( 'outline', get_option( 'igfs_btn_style' ) ); ?>> <?php esc_html_e( 'Outline only', 'ig-feed-sync' ); ?></label><br>
						<label><?php esc_html_e( 'Rounded corners', 'ig-feed-sync' ); ?> <input name="igfs_btn_radius" type="number" min="0" max="60" class="small-text" value="<?php echo esc_attr( (int) get_option( 'igfs_btn_radius', 0 ) ); ?>"> px</label><br>
						<label><input name="igfs_btn_upper" type="checkbox" value="1" <?php checked( get_option( 'igfs_btn_upper' ) ); ?>> <?php esc_html_e( 'Uppercase text', 'ig-feed-sync' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sync', 'ig-feed-sync' ); ?></th>
					<td><label><input name="igfs_enabled" type="checkbox" value="1" <?php checked( get_option( 'igfs_enabled' ) ); ?>> <?php esc_html_e( 'Active (n8n can write)', 'ig-feed-sync' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'n8n connection', 'ig-feed-sync' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Site URL', 'ig-feed-sync' ); ?></th>
				<td><code><?php echo esc_html( home_url() ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Site key (for n8n)', 'ig-feed-sync' ); ?></th>
				<td><input type="text" class="large-text code" readonly onfocus="this.select()" value="<?php echo esc_attr( get_option( 'igfs_key', '' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Paste into the key field of the n8n Clientes list. It is the same for every account on this site.', 'ig-feed-sync' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Last n8n request', 'ig-feed-sync' ); ?></th>
				<td><?php echo $last_sync ? esc_html( wp_date( $fmt, $last_sync ) ) : '—'; ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Accounts', 'ig-feed-sync' ); ?></th>
				<td>
					<?php foreach ( array_keys( igfs_accounts() ) as $name ) : ?>
						<?php
						$last    = (int) get_option( igfs_opt( 'igfs_last_post_at', $name ), 0 );
						$prof    = (array) get_option( igfs_opt( 'igfs_profile', $name ), array() );
						$status  = (array) get_option( igfs_opt( 'igfs_status', $name ), array() );
						?>
						<div style="display:flex;gap:12px;align-items:center;margin-bottom:12px">
							<?php echo ! empty( $prof['avatar_id'] ) ? wp_get_attachment_image( (int) $prof['avatar_id'], array( 48, 48 ), false, array( 'style' => 'border-radius:50%;width:48px;height:48px;object-fit:cover' ) ) : '<span style="display:inline-block;width:48px;height:48px;border-radius:50%;background:#ddd"></span>'; ?>
							<div>
								<strong><?php echo esc_html( $name ); ?></strong>
								<?php if ( ! empty( $prof['full_name'] ) ) : ?>
									— <?php echo esc_html( $prof['full_name'] ); ?>, <?php echo esc_html( number_format_i18n( (int) $prof['followers'] ) ); ?> <?php esc_html_e( 'followers', 'ig-feed-sync' ); ?>
								<?php endif; ?>
								<br>
								<?php if ( ! empty( $status['error'] ) ) : ?>
									<span style="color:#b32d2e">✗ <?php echo esc_html( $status['error'] ); ?> (<?php echo esc_html( wp_date( $fmt, (int) $status['at'] ) ); ?>)</span>
								<?php elseif ( ! empty( $status['at'] ) ) : ?>
									<span style="color:#007017">✓ <?php esc_html_e( 'Profile read on', 'ig-feed-sync' ); ?> <?php echo esc_html( wp_date( $fmt, (int) $status['at'] ) ); ?></span>
								<?php else : ?>
									<span><?php esc_html_e( 'Not synced yet.', 'ig-feed-sync' ); ?></span>
								<?php endif; ?>
								· <?php echo esc_html( number_format_i18n( igfs_account_count( $name ) ) ); ?> <?php esc_html_e( 'published', 'ig-feed-sync' ); ?>
								· <?php esc_html_e( 'Latest post:', 'ig-feed-sync' ); ?> <?php echo $last ? esc_html( wp_date( $fmt, $last ) ) : '—'; ?>
							</div>
						</div>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Check that the name and photo belong to the right account: a misspelled name may match another Instagram account.', 'ig-feed-sync' ); ?></p>
					(<?php echo esc_html( (int) $count->publish ); ?> <?php esc_html_e( 'published in total', 'ig-feed-sync' ); ?>)
				</td>
			</tr>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'The current key will stop working. Continue?', 'ig-feed-sync' ) ); ?>');">
			<input type="hidden" name="action" value="igfs_regenerate_key">
			<?php wp_nonce_field( 'igfs_regenerate_key' ); ?>
			<?php submit_button( __( 'Generate new key', 'ig-feed-sync' ), 'secondary', 'submit', false ); ?>
		</form>
		<h2><?php esc_html_e( 'Delete everything and start over', 'ig-feed-sync' ); ?></h2>
		<p><?php esc_html_e( 'Deletes all posts (including those in the trash), the images and the profile photos, and forgets the date of the last post of each account. The settings and the key are kept. The next n8n run imports everything again from the start date of each account.', 'ig-feed-sync' ); ?></p>
		<p><?php esc_html_e( 'To delete only some posts, use the list under Instagram: select them and choose "Delete with images". Deleted this way, they come back on the next import if they are within the dates or in Extra posts. Moved to the trash, they do not come back.', 'ig-feed-sync' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete all Instagram posts and images from this site? This cannot be undone.', 'ig-feed-sync' ) ); ?>');">
			<input type="hidden" name="action" value="igfs_reset">
			<?php wp_nonce_field( 'igfs_reset' ); ?>
			<?php submit_button( __( 'Delete everything and start over', 'ig-feed-sync' ), 'delete', 'submit', false ); ?>
		</form>
		<h2><?php esc_html_e( 'Shortcodes', 'ig-feed-sync' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( array_keys( igfs_accounts() ) as $i => $name ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $name ); ?><?php echo 0 === $i ? ' (' . esc_html__( 'main', 'ig-feed-sync' ) . ')' : ''; ?></th>
					<td>
						<code>[igfs_feed<?php echo 0 === $i ? '' : ' account="' . esc_html( $name ) . '"'; ?> layout="cards" num="7" featured="tall"]</code><br>
						<code>[igfs_feed<?php echo 0 === $i ? '' : ' account="' . esc_html( $name ) . '"'; ?> layout="highlight" num="9" title="@<?php echo esc_html( $name ); ?>" button="<?php esc_html_e( 'See more on Instagram', 'ig-feed-sync' ); ?>"]</code><br>
						<code>[igfs_feed<?php echo 0 === $i ? '' : ' account="' . esc_html( $name ) . '"'; ?> layout="cards" num="9" cols="3" slider="1"]</code><br>
						<code>[igfs_feed<?php echo 0 === $i ? '' : ' account="' . esc_html( $name ) . '"'; ?> layout="highlight" num="12" cols="4" slider="1" header="0"]</code>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<p class="description"><?php esc_html_e( 'Options: layout="cards|highlight", num (number of posts), cols (columns), featured="1|tall|0" (1st post at 2x2, 1x2 or normal), ratio="1|4/5|auto", width="1100" (maximum width in px), title, button (button="" hides the button), account (other account), header="1|0" (header), lightbox="1|0", slider="1" (posts in one row with arrows; cols sets how many are visible on desktop, 1 on mobile).', 'ig-feed-sync' ); ?></p>
		<p class="description"><?php esc_html_e( 'Hex colors: bg="#f5f1ec" (card background in the cards layout), btn_bg="#111111" (button background), btn_color="#ffffff" (button text). Without bg, the background is white; without btn_bg and btn_color, the colors from the settings are used.', 'ig-feed-sync' ); ?></p>
	</div>
	<?php
}
