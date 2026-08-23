<?php

/**
 * Vendor script presets for the consent kit.
 *
 * A tag is *data*: a category, a placement, and a code template with named placeholders. That is
 * what lets the consent runtime hold a tag back and then release it, and what lets an editor add
 * Google Analytics without pasting a snippet they cannot read.
 *
 * `category` is the promise. `necessary` tags render immediately; everything else renders as
 * `type="text/plain"` and is promoted only when its category has been granted. A preset in the
 * wrong category is the one bug in a consent system that matters, so each is stated with the
 * reason.
 *
 * `{{ placeholder }}` values come from the script row's own `params`, never from the
 * questionnaire — a measurement ID is configuration, not a legal fact.
 *
 * @var array<string, array<string, mixed>>
 */

return [
    'ga4' => [
        'name' => 'Google Analytics 4',
        'category' => 'analytics',
        'placement' => 'head',
        'params' => ['measurementId' => 'Measurement ID (G-…)'],
        'cookies' => ['_ga', '_ga_*'],
        'privacyUrl' => 'https://policies.google.com/privacy',
        'code' => '<script async src="https://www.googletagmanager.com/gtag/js?id={{ measurementId }}"></script>' . "\n"
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',\'{{ measurementId }}\');</script>',
    ],
    'gtm' => [
        'name' => 'Google Tag Manager',
        'category' => 'analytics',
        'placement' => 'head',
        'params' => ['containerId' => 'Container ID (GTM-…)'],
        'cookies' => ['_ga', '_gid'],
        'privacyUrl' => 'https://policies.google.com/privacy',
        // GTM can load anything, so it is categorised by its worst case, not its intent.
        'note' => 'Tag Manager can load marketing tags. If yours does, move this to the marketing category or Consent Mode will be the only thing standing between you and a broken promise.',
        'code' => '<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({\'gtm.start\':new Date().getTime(),event:\'gtm.js\'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!=\'dataLayer\'?\'&l=\'+l:\'\';j.async=true;j.src=\'https://www.googletagmanager.com/gtm.js?id=\'+i+dl;f.parentNode.insertBefore(j,f);})(window,document,\'script\',\'dataLayer\',\'{{ containerId }}\');</script>',
    ],
    'meta-pixel' => [
        'name' => 'Meta Pixel',
        'category' => 'marketing',
        'placement' => 'head',
        'params' => ['pixelId' => 'Pixel ID'],
        'cookies' => ['_fbp', 'fr'],
        'privacyUrl' => 'https://www.facebook.com/privacy/policy/',
        'code' => '<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,\'script\',\'https://connect.facebook.net/en_US/fbevents.js\');fbq(\'init\',\'{{ pixelId }}\');fbq(\'track\',\'PageView\');</script>',
    ],
    'google-ads' => [
        'name' => 'Google Ads conversion tracking',
        'category' => 'marketing',
        'placement' => 'head',
        'params' => ['conversionId' => 'Conversion ID (AW-…)'],
        'cookies' => ['_gcl_au'],
        'privacyUrl' => 'https://policies.google.com/privacy',
        'code' => '<script async src="https://www.googletagmanager.com/gtag/js?id={{ conversionId }}"></script>' . "\n"
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',\'{{ conversionId }}\');</script>',
    ],
    'linkedin' => [
        'name' => 'LinkedIn Insight Tag',
        'category' => 'marketing',
        'placement' => 'body',
        'params' => ['partnerId' => 'Partner ID'],
        'cookies' => ['li_sugr', 'bcookie'],
        'privacyUrl' => 'https://www.linkedin.com/legal/privacy-policy',
        'code' => '<script>_linkedin_partner_id="{{ partnerId }}";window._linkedin_data_partner_ids=window._linkedin_data_partner_ids||[];window._linkedin_data_partner_ids.push(_linkedin_partner_id);</script><script async src="https://snap.licdn.com/li.lms-analytics/insight.min.js"></script>',
    ],
    'tiktok' => [
        'name' => 'TikTok Pixel',
        'category' => 'marketing',
        'placement' => 'head',
        'params' => ['pixelId' => 'Pixel ID'],
        'cookies' => ['_ttp'],
        'privacyUrl' => 'https://www.tiktok.com/legal/privacy-policy',
        'code' => '<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e,n){var r="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=r,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript",o.async=!0,o.src=r+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load("{{ pixelId }}");ttq.page();}(window,document,"ttq");</script>',
    ],
    'hotjar' => [
        'name' => 'Hotjar',
        'category' => 'analytics',
        'placement' => 'head',
        'params' => ['siteId' => 'Site ID'],
        'cookies' => ['_hj*'],
        'privacyUrl' => 'https://www.hotjar.com/legal/policies/privacy/',
        'note' => 'Session recording can capture the contents of forms. Declare it as sensitive data if you have not masked inputs.',
        'code' => '<script>(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:{{ siteId }},hjsv:6};a=o.getElementsByTagName(\'head\')[0];r=o.createElement(\'script\');r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;a.appendChild(r);})(window,document,\'https://static.hotjar.com/c/hotjar-\',\'.js?sv=\');</script>',
    ],
    'clarity' => [
        'name' => 'Microsoft Clarity',
        'category' => 'analytics',
        'placement' => 'head',
        'params' => ['projectId' => 'Project ID'],
        'cookies' => ['_clck', '_clsk'],
        'privacyUrl' => 'https://privacy.microsoft.com/privacystatement',
        'code' => '<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","{{ projectId }}");</script>',
    ],
    'plausible' => [
        'name' => 'Plausible',
        // Cookieless and no personal data, so it is genuinely necessary-safe. Listed anyway, in
        // the necessary category, because "we use analytics" still belongs in the policy.
        'category' => 'necessary',
        'placement' => 'head',
        'params' => ['domain' => 'Domain'],
        'cookies' => [],
        'privacyUrl' => 'https://plausible.io/privacy',
        'code' => '<script defer data-domain="{{ domain }}" src="https://plausible.io/js/script.js"></script>',
    ],
    'fathom' => [
        'name' => 'Fathom Analytics',
        'category' => 'necessary',
        'placement' => 'head',
        'params' => ['siteId' => 'Site ID'],
        'cookies' => [],
        'privacyUrl' => 'https://usefathom.com/privacy',
        'code' => '<script src="https://cdn.usefathom.com/script.js" data-site="{{ siteId }}" defer></script>',
    ],
    'youtube' => [
        'name' => 'YouTube embeds',
        'category' => 'marketing',
        'placement' => 'none',
        'params' => [],
        'cookies' => ['VISITOR_INFO1_LIVE', 'YSC'],
        'privacyUrl' => 'https://policies.google.com/privacy',
        'note' => 'No tag to inject — this entry exists so the cookie policy lists what an embed sets, and so the consent kit can block the iframe.',
        'code' => '',
    ],
    'intercom' => [
        'name' => 'Intercom',
        'category' => 'preferences',
        'placement' => 'body',
        'params' => ['appId' => 'App ID'],
        'cookies' => ['intercom-*'],
        'privacyUrl' => 'https://www.intercom.com/legal/privacy',
        'code' => '<script>window.intercomSettings={app_id:"{{ appId }}"};(function(){var w=window;var ic=w.Intercom;if(typeof ic==="function"){ic(\'reattach_activator\');ic(\'update\',w.intercomSettings);}else{var d=document;var i=function(){i.c(arguments)};i.q=[];i.c=function(args){i.q.push(args)};w.Intercom=i;var l=function(){var s=d.createElement(\'script\');s.type=\'text/javascript\';s.async=true;s.src=\'https://widget.intercom.io/widget/{{ appId }}\';var x=d.getElementsByTagName(\'script\')[0];x.parentNode.insertBefore(s,x);};l();}})();</script>',
    ],
    'stripe' => [
        'name' => 'Stripe.js',
        // Fraud detection is part of taking a payment, and a checkout that will not load is not a
        // privacy win. Necessary, and said out loud in the policy.
        'category' => 'necessary',
        'placement' => 'head',
        'params' => [],
        'cookies' => ['__stripe_mid', '__stripe_sid'],
        'privacyUrl' => 'https://stripe.com/privacy',
        'code' => '<script src="https://js.stripe.com/v3/"></script>',
    ],
    'recaptcha' => [
        'name' => 'Google reCAPTCHA',
        'category' => 'necessary',
        'placement' => 'head',
        'params' => ['siteKey' => 'Site key'],
        'cookies' => ['_GRECAPTCHA'],
        'privacyUrl' => 'https://policies.google.com/privacy',
        'code' => '<script src="https://www.google.com/recaptcha/api.js?render={{ siteKey }}" async defer></script>',
    ],
];
