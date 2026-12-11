/* TACA settings page: while the agent is being set up, check again every 15 seconds (for up to 5 minutes). */
(function () {
	var key = 'tacaWpRefreshes';
	var card = document.querySelector('[data-taca-state="setting_up"]');
	if (!card) { try { sessionStorage.removeItem(key); } catch (e) {} return; }
	var count = Number(window.sessionStorage ? sessionStorage.getItem(key) || 0 : 0);
	if (count >= 20) return;
	setTimeout(function () {
		try { sessionStorage.setItem(key, String(count + 1)); } catch (e) {}
		window.location.reload();
	}, 15000);
})();
