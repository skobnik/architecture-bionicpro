import Keycloak from 'keycloak-js';

const keycloakConfig = {
  url: 'http://localhost:8080',
  realm: 'reports-realm',
  clientId: 'reports-frontend'
};

const keycloak = new Keycloak(keycloakConfig);

let initPromise: Promise<boolean> | null = null;

export const initKeycloak = async () => {
  if (initPromise) {
    console.log('⚠️ Keycloak already initializing, returning existing promise');
    return initPromise;
  }
  
  console.log('🔐 Initializing Keycloak with PKCE');
  initPromise = keycloak.init({
    onLoad: 'check-sso',
    pkceMethod: 'S256',
    checkLoginIframe: false
  });
  
  try {
    const authenticated = await initPromise;
    console.log('✅ Keycloak initialized, authenticated:', authenticated);
    return authenticated;
  } catch (error) {
    console.error('❌ Keycloak init error:', error);
    initPromise = null;
    throw error;
  }
};

export default keycloak;