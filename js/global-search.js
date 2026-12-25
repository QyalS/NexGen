function handleSearch() {
    const query = document.getElementById('global-search').value;
    if (currentRole === 'customer') {
        renderCustomerCatalog(query);
    } else if (currentRole === 'admin') {
        handleAdminSearch(query);
    }
}
