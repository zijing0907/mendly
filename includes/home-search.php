<?php
// The search for services: what needs fixing, and where. On the home page it leads to
// Browse Services, also without scripts. There ($choices is what the address says, see
// browse.php) it is filled in, and new results come without a new page.
// Suggestions while somebody types: assets/js/search.js.
$searchText  = $choices['search'] ?? '';
$searchPlace = $choices['location'] ?? '';
$places      = searchStates($conn);
if ($searchPlace !== '' && !in_array($searchPlace, $places, true)) {
    $places[] = $searchPlace;   // a state without experts, from an address
}
?>
<form class="hero-search" id="searchForm" action="pages/browse-services.php" method="get" role="search"<?php echo isset($choices) ? ' data-results' : ''; ?>>
    <div class="search-field">
        <?php echo icon('search'); ?>
        <label for="heroSearch" class="visually-hidden">What needs fixing?</label>
        <input
            id="heroSearch"
            type="text"
            name="search"
            value="<?php echo e($searchText); ?>"
            placeholder="What needs fixing?"
            maxlength="100"
            autocomplete="off"
            autocapitalize="none"
            spellcheck="false"
            enterkeyhint="search"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="searchOptions"
        >
        <button type="button" class="search-clear" id="searchClear" aria-label="Clear search" hidden><?php echo icon('close'); ?></button>
    </div>

    <div class="search-panel" id="searchPanel" hidden>
        <ul class="search-options" id="searchOptions" role="listbox" aria-label="Suggestions"></ul>
        <p class="search-note" id="searchNote"></p>
    </div>
    <p class="visually-hidden" id="searchStatus" role="status"></p>

    <div class="search-place">
        <?php echo icon('map-pin'); ?>
        <label for="heroLocation" class="visually-hidden">Location</label>
        <select id="heroLocation" name="location" data-pick="all">
            <option value="">All Malaysia</option>
            <?php foreach ($places as $place): ?>
                <option value="<?php echo e($place); ?>"<?php echo $place === $searchPlace ? ' selected' : ''; ?>><?php echo e($place); ?></option>
            <?php endforeach; ?>
        </select>
        <?php echo icon('chevron-down'); ?>
    </div>

    <button type="submit" class="btn btn-main">Search</button>
</form>
