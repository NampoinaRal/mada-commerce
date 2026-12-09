/**
 * Data given by WordPress when the page loads (see `Admin_App::boot_data()`).
 */

const EMPTY = {
	page: '',
	screen: '',
	user: { id: 0, name: '', role: null, capabilities: [] },
	pages: [],
};

/**
 * Start data of the application.
 *
 * @return {{page: string, screen: string, user: Object, pages: Object[]}} Data.
 */
export function getBootData() {
	return { ...EMPTY, ...( window.madaCommerceAdmin ?? {} ) };
}

/**
 * Whether the current member has a MadaCommerce capability. Only decides what to show: the API checks again.
 *
 * @param {string} capability Capability, such as `madacommerce_manage_members`.
 * @return {boolean} Whether the member has it.
 */
export function can( capability ) {
	return getBootData().user.capabilities.includes( capability );
}
