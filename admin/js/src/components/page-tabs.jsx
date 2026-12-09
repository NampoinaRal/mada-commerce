/**
 * Internal dependencies
 */
import Link from './link';

/**
 * Tabs of a page, each a view kept in the URL.
 *
 * @param {Object}                                     props
 * @param {string}                                     props.label   Name of the navigation.
 * @param {{tab: string, label: string, to: Object}[]} props.tabs    Tabs.
 * @param {string}                                     props.current Current tab.
 * @return {Element} Element.
 */
export default function PageTabs( { label, tabs, current } ) {
	return (
		<nav className="nav-tab-wrapper madacommerce-tabs" aria-label={ label }>
			{ tabs.map( ( { tab, label: text, to } ) => (
				<Link
					key={ tab }
					to={ to }
					className={
						tab === current ? 'nav-tab nav-tab-active' : 'nav-tab'
					}
					aria-current={ tab === current ? 'page' : undefined }
				>
					{ text }
				</Link>
			) ) }
		</nav>
	);
}
