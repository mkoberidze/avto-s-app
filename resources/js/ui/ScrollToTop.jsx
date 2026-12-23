import { useEffect } from 'react';
import { useLocation, useNavigationType } from 'react-router-dom';

/**
 * Opens every new page at the top. Back/forward (POP) is left to the browser,
 * and query-string changes (catalog filters) keep the position.
 */
export default function ScrollToTop() {
    const { pathname } = useLocation();
    const navigationType = useNavigationType();
    useEffect(() => {
        if (navigationType !== 'POP') window.scrollTo(0, 0);
    }, [pathname, navigationType]);
    return null;
}
