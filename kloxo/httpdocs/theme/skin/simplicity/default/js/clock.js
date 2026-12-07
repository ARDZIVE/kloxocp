	// The clock shows SERVER time (the zone chosen on Server > Timezone), not the browser's zone:
	// the page prints the server's H:i:s in the element; the first tick measures how far that is
	// from the browser's time of day and keeps that offset, so list dates and the clock always agree.
	var kloxoClockDelta = null;

	function startTime(id) {
		var el = document.getElementById(id);
		var today = new Date();
		var secs = today.getHours() * 3600 + today.getMinutes() * 60 + today.getSeconds();

		if (kloxoClockDelta === null) {
			kloxoClockDelta = 0;
			var m = el ? /(\d{1,2}):(\d{2}):(\d{2})/.exec(el.textContent || '') : null;
			if (m) {
				kloxoClockDelta = (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]) - secs;
			}
		}

		secs = (((secs + kloxoClockDelta) % 86400) + 86400) % 86400;
		var h = checkTime(Math.floor(secs / 3600));
		var mi = checkTime(Math.floor(secs % 3600 / 60));
		var s = checkTime(secs % 60);
		// textContent (security UU3).
		if (el) {
			el.textContent = "\u00a0" + h + ":" + mi + ":" + s + "\u00a0";
		}
		t = setTimeout(function(){startTime(id)}, 1000);
	}

	function checkTime(i) {
		if (i < 10) {
			i = "0" + i;
 		}

		return i;
	}
