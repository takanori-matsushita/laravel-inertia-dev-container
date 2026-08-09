import { GlobalRegistrator } from '@happy-dom/global-registrator';

// Base URL matches the app's actual Sail-exposed origin (compose.yaml APP_PORT / Ziggy's
// configured `url`). Inertia's router constructs absolute URLs from `window.location`, so
// without this it fails on any page component that renders Inertia's <App>/<Link>/<Form>.
GlobalRegistrator.register({ url: 'http://localhost:8080/' });
