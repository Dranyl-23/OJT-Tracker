(function () {
    try {
        var theme = localStorage.getItem('ojt-theme');
        var dark = theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches);
        if (dark) {
            document.documentElement.classList.add('dark');
        }
        document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        document.documentElement.style.backgroundColor = dark ? '#141414' : '#ffffff';
    } catch (e) {}
})();
