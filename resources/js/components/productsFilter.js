import { buildQueryString, templateRequest, withMinimumDelay } from "../common/helpers";

export function productsFilter() {
	return {
		category: "",
		resultsHtml: "",
		loading: false,
		loadingMore: false,
		page: 1,
		hasMore: false,

		init() {
			this.updatePagination(this.$root.querySelector(".b-products-content"));
			this.$watch("category", () => this.renderResults());
		},

		updatePagination(contentEl) {
			this.hasMore = contentEl?.dataset.hasMore === "1";
			this.page = Number(contentEl?.dataset.nextPage) || 1;
		},

		async renderResults() {
			this.loading = true;

			try {
				const query = buildQueryString({ category: this.category });
				const { html, content } = await withMinimumDelay(templateRequest(`/api/products${query}`));

				this.resultsHtml = content;
				this.updatePagination(html.body.firstElementChild);
			} finally {
				this.loading = false;
			}
		},

		async loadMore() {
			this.loadingMore = true;

			try {
				const query = buildQueryString({ category: this.category, page: this.page });
				const { html } = await withMinimumDelay(templateRequest(`/api/products${query}`));

				const newContent = html.body.firstElementChild;

				this.$root.querySelector(".b-products-content").append(...newContent.children);
				this.updatePagination(newContent);
			} finally {
				this.loadingMore = false;
			}
		},
	};
}
