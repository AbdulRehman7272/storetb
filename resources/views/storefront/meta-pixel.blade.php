<script>
    (() => {
        const pixelId = '2322452335172458';
        const consentValue = () => window.TBRAND?.consent?.marketing ?? window.TBRAND_CONSENT?.marketing;
        const isDenied = () => [false, 0, '0', 'denied', 'rejected'].includes(consentValue());

        window.tbrandMetaTrackingAllowed = () => !isDenied();
        window.tbrandLoadMetaPixel = () => {
            if (isDenied() || window.fbq?.loaded) return;
            !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
            n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
            n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
            t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
            document,'script','https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', pixelId);
            fbq('track', 'PageView');
        };

        window.tbrandLoadMetaPixel();
        window.addEventListener('tbrand:consent-changed', () => {
            if (isDenied()) {
                if (typeof window.fbq === 'function') window.fbq('consent', 'revoke');
                return;
            }
            if (window.fbq?.loaded) window.fbq('consent', 'grant');
            window.tbrandLoadMetaPixel();
        });
    })();
</script>
