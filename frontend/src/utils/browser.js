const IN_APP_PATTERNS = [
    { name: 'Messenger', pattern: /Messenger|Orca(?:-Android)?|FB_IAB\/ORC|FBAN\/Messenger/i },
    { name: 'Facebook', pattern: /FBAN|FBAV|FB_IAB|FBIOS|FB4A/i },
    { name: 'Instagram', pattern: /Instagram/i },
    { name: 'TikTok', pattern: /BytedanceWebview|Musical_ly|TikTok/i },
    { name: 'LINE', pattern: /Line\//i },
    { name: 'WeChat', pattern: /MicroMessenger/i },
    { name: 'Snapchat', pattern: /Snapchat/i },
    { name: 'Google app', pattern: /GSA\//i },
    { name: 'in-app browser', pattern: /;\s*wv\)/i },
];

/** Detect embedded mobile WebViews (e.g. Messenger) that drop OAuth session cookies or block Google login. */
export function detectInAppBrowser(userAgent = typeof navigator !== 'undefined' ? navigator.userAgent : '') {
    if (!userAgent) {
        return { isInApp: false, name: '' };
    }

    for (const entry of IN_APP_PATTERNS) {
        if (entry.pattern.test(userAgent)) {
            return { isInApp: true, name: entry.name };
        }
    }

    return { isInApp: false, name: '' };
}
