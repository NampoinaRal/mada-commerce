/**
 * WordPress dependencies
 */
import { Button } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Count of items and page buttons of a collection.
 *
 * @param {Object}                 props
 * @param {Object}                 props.meta         `total`, `total_pages`, `page`.
 * @param {(page: number) => void} props.onChangePage Opens a page.
 * @return {Element} Element.
 */
export default function Pagination( { meta, onChangePage } ) {
	const { total, total_pages: pages, page } = meta;

	return (
		<div className="madacommerce-pagination">
			<span>
				{ sprintf(
					/* translators: %d: number of items. */
					_n( '%d item', '%d items', total, 'mada-commerce' ),
					total
				) }
			</span>
			{ pages > 1 && (
				<>
					<Button
						variant="secondary"
						size="compact"
						disabled={ page <= 1 }
						onClick={ () => onChangePage( page - 1 ) }
					>
						{ __( 'Previous page', 'mada-commerce' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'mada-commerce' ),
							page,
							pages
						) }
					</span>
					<Button
						variant="secondary"
						size="compact"
						disabled={ page >= pages }
						onClick={ () => onChangePage( page + 1 ) }
					>
						{ __( 'Next page', 'mada-commerce' ) }
					</Button>
				</>
			) }
		</div>
	);
}
