export function vipPreviewCountdown({ target }) {
	return {
		target: new Date(target),
		interval: null,
		days: "00",
		hours: "00",
		minutes: "00",
		seconds: "00",

		init() {
			this.tick();
			this.interval = setInterval(() => this.tick(), 1000);
		},

		destroy() {
			clearInterval(this.interval);
		},

		tick() {
			const remaining = Math.max(0, this.target.getTime() - Date.now());
			const totalSeconds = Math.floor(remaining / 1000);

			this.days = this.pad(Math.floor(totalSeconds / 86400));
			this.hours = this.pad(Math.floor((totalSeconds % 86400) / 3600));
			this.minutes = this.pad(Math.floor((totalSeconds % 3600) / 60));
			this.seconds = this.pad(totalSeconds % 60);

			if (remaining <= 0) {
				clearInterval(this.interval);
			}
		},

		pad(value) {
			return String(value).padStart(2, "0");
		},
	};
}
