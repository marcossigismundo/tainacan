<?php
/**
 * Collections section of the dashboard. Included by Dashboard::render_collections_section().
 *
 * @var \Tainacan\Dashboard $this
 * @var array               $prefs Order, view and pinned collections of the current user.
 * @var array               $cards Collection cards, already prepared and sorted.
 */

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

$tainacan_has_items_link = ! $this->has_admin_ui_option( 'hideDashboardCollectionCardsItemsButton' );
$tainacan_views          = array(
	'cards' => array(
		'label' => __( 'View as cards', 'tainacan' ),
		'icon'  => 'viewcards',
	),
	'list'  => array(
		'label' => __( 'View as list', 'tainacan' ),
		'icon'  => 'viewtable',
	),
);

?>
<section
		id="tainacan-dashboard-collections"
		class="tainacan-dashboard-collections is-<?php echo esc_attr( $prefs['view'] ); ?>-view"
		aria-labelledby="tainacan-dashboard-collections-title">

	<div class="tainacan-dashboard-collections__header">
		<h2 id="tainacan-dashboard-collections-title">
			<?php esc_html_e( 'Collections in this repository', 'tainacan' ); ?>
			<span class="tainacan-dashboard-collections__total"><?php echo esc_html( number_format_i18n( count( $cards ) ) ); ?></span>
		</h2>

		<?php if ( count( $cards ) > 1 ) : ?>
			<?php // The controls depend on JavaScript, which is what makes them visible. ?>
			<div class="tainacan-dashboard-collections__controls" hidden>
				<div class="tainacan-dashboard-collections__search">
					<label class="screen-reader-text" for="tainacan-dashboard-collections-search"><?php esc_html_e( 'Search collections by name or description', 'tainacan' ); ?></label>
					<span class="icon" aria-hidden="true"><?php echo wp_kses( $this->get_svg_icon( 'search' ), wp_kses_allowed_html( 'tainacan_menu_link' ) ); ?></span>
					<input
							type="search"
							id="tainacan-dashboard-collections-search"
							autocomplete="off"
							placeholder="<?php esc_attr_e( 'Search by name or description', 'tainacan' ); ?>">
				</div>
				<div class="tainacan-dashboard-collections__order">
					<label for="tainacan-dashboard-collections-order"><?php esc_html_e( 'Sort by', 'tainacan' ); ?></label>
					<select id="tainacan-dashboard-collections-order">
						<?php foreach ( $this->get_collections_orders() as $tainacan_order => $tainacan_order_label ) : ?>
							<option value="<?php echo esc_attr( $tainacan_order ); ?>" <?php selected( $prefs['order'], $tainacan_order ); ?>><?php echo esc_html( $tainacan_order_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="tainacan-dashboard-collections__views" role="group" aria-label="<?php esc_attr_e( 'View mode', 'tainacan' ); ?>">
					<?php foreach ( $tainacan_views as $tainacan_view => $tainacan_view_args ) : ?>
						<button
								type="button"
								data-view="<?php echo esc_attr( $tainacan_view ); ?>"
								title="<?php echo esc_attr( $tainacan_view_args['label'] ); ?>"
								aria-label="<?php echo esc_attr( $tainacan_view_args['label'] ); ?>"
								aria-pressed="<?php echo $prefs['view'] === $tainacan_view ? 'true' : 'false'; ?>">
							<span class="icon" aria-hidden="true"><?php echo wp_kses( $this->get_svg_icon( $tainacan_view_args['icon'] ), wp_kses_allowed_html( 'tainacan_menu_link' ) ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<p class="tainacan-dashboard-collections__status" role="status"></p>

	<?php if ( empty( $cards ) ) : ?>
		<p class="tainacan-dashboard-collections__empty"><?php esc_html_e( 'There are no collections to show here yet.', 'tainacan' ); ?></p>
	<?php else : ?>
		<ul class="tainacan-dashboard-collections__list">
			<?php
			foreach ( $cards as $tainacan_card ) :
				$tainacan_name          = '' !== $tainacan_card['name'] ? $tainacan_card['name'] : __( '(no name)', 'tainacan' );
				$tainacan_status        = $tainacan_card['collection']->get_status();
				$tainacan_status_object = 'publish' !== $tainacan_status ? get_post_status_object( $tainacan_status ) : null;
				?>
				<li
						id="<?php echo esc_attr( $tainacan_card['id'] ); ?>"
						class="tainacan-dashboard-collection"
						data-collection-id="<?php echo esc_attr( $tainacan_card['collection_id'] ); ?>"
						data-name="<?php echo esc_attr( $tainacan_card['name'] ); ?>"
						data-items-count="<?php echo esc_attr( $tainacan_card['items_count'] ); ?>"
						data-created="<?php echo esc_attr( $tainacan_card['created'] ); ?>">
					<div class="tainacan-dashboard-collection__header">
						<span class="tainacan-dashboard-collection__thumbnail" aria-hidden="true">
							<?php if ( $tainacan_card['thumbnail'] ) : ?>
								<img src="<?php echo esc_url( $tainacan_card['thumbnail'] ); ?>" alt="" width="44" height="44" loading="lazy">
								<?php
							else :
								echo wp_kses( $tainacan_card['icon'], wp_kses_allowed_html( 'tainacan_menu_link' ) );
							endif;
							?>
						</span>
						<div class="tainacan-dashboard-collection__heading">
							<h3>
								<?php if ( $tainacan_has_items_link ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $this->vue_component_page_slug . '#/collections/' . $tainacan_card['collection_id'] . '/items' ) ); ?>"><?php echo esc_html( $tainacan_name ); ?></a>
									<?php
								else :
									echo esc_html( $tainacan_name );
								endif;
								?>
							</h3>
							<p>
								<?php
									echo esc_html(
										sprintf(
										/* translators: %s: number of items */
											_n( '%s item', '%s items', $tainacan_card['items_count'], 'tainacan' ),
											number_format_i18n( $tainacan_card['items_count'] )
										)
									);
								?>
								<?php if ( $tainacan_status_object ) : ?>
									<span class="tainacan-dashboard-collection__status"><?php echo esc_html( $tainacan_status_object->label ); ?></span>
								<?php endif; ?>
							</p>
						</div>
						<button
								type="button"
								class="tainacan-dashboard-collection__pin"
								hidden
								title="<?php echo $tainacan_card['is_pinned'] ? esc_attr__( 'Unpin', 'tainacan' ) : esc_attr__( 'Pin to the top', 'tainacan' ); ?>"
								aria-label="
								<?php
									/* translators: %s: collection name */
									echo esc_attr( sprintf( __( 'Pin "%s" to the top', 'tainacan' ), $tainacan_name ) );
								?>
								"
								aria-pressed="<?php echo $tainacan_card['is_pinned'] ? 'true' : 'false'; ?>">
							<span class="icon" aria-hidden="true"><?php echo wp_kses( $this->get_svg_icon( 'pin' ), wp_kses_allowed_html( 'tainacan_menu_link' ) ); ?></span>
						</button>
					</div>
					<?php if ( $tainacan_card['description'] ) : ?>
						<p class="tainacan-dashboard-card-description"><?php echo esc_html( wp_strip_all_tags( $tainacan_card['description'] ) ); ?></p>
					<?php endif; ?>
					<?php call_user_func( $tainacan_card['content'], $tainacan_card['content_args'] ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

</section>
