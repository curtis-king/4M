<input type="checkbox" class="rounded border-ink-200 text-primary-600 focus:ring-primary-500"
    aria-label="Tout sélectionner sur la page"
    :checked="pageAll" :indeterminate="pageSome" @click="togglePage()">
