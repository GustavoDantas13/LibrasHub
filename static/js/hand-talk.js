(() => {
    const token = document.currentScript?.dataset.handTalkToken?.trim();
    if (!token || document.querySelector('[data-librashub-hand-talk]')) return;

    const script = document.createElement('script');
    script.src = 'https://plugin.handtalk.me/web/latest/handtalk.min.js';
    script.async = true;
    script.dataset.librashubHandTalk = 'true';
    script.addEventListener('load', () => {
        try {
            if (typeof window.HT !== 'function') throw new Error('Plugin indisponível.');
            new window.HT({token, side: 'right', mobileEnabled: true});
        } catch (error) {
            script.remove();
            console.warn('Hand Talk:', error.message);
        }
    }, {once: true});
    script.addEventListener('error', () => {
        script.remove();
        console.warn('O Hand Talk não pôde ser carregado.');
    }, {once: true});
    document.head.appendChild(script);
})();
