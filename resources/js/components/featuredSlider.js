import Swiper from "swiper";
import { Autoplay, EffectFade, Pagination } from "swiper/modules";

import "swiper/css";
import "swiper/css/effect-fade";
import "swiper/css/pagination";

export function featuredSlider() {
	return {
		swiper: null,

		init() {
			this.swiper = new Swiper(this.$refs.swiper, {
				modules: [EffectFade, Autoplay, Pagination],
				slidesPerView: 1,
				effect: "fade",
				fadeEffect: { crossFade: true },
				autoplay: {
					delay: 10000,
					disableOnInteraction: false,
				},
				pagination: {
					el: this.$refs.pagination,
					clickable: true,
				},
			});
		},

		destroy() {
			this.swiper?.destroy();
			this.swiper = null;
		},
	};
}
