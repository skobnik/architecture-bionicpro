import React, { useEffect, useState } from 'react';
import ReportPage from './components/ReportPage';
import keycloak, { initKeycloak } from './keycloak';

const App: React.FC = () => {
  const [initialized, setInitialized] = useState(false);
  const [authenticated, setAuthenticated] = useState(false);

  useEffect(() => {
    initKeycloak().then((auth) => {
      setAuthenticated(auth || false);
      setInitialized(true);
    }).catch((error) => {
      console.error('Init failed:', error);
      setInitialized(true);
    });
  }, []);

  if (!initialized) {
    return <div className="flex items-center justify-center min-h-screen">Loading Keycloak...</div>;
  }

  return (
    <div className="App">
      <ReportPage keycloak={keycloak} authenticated={authenticated} />
    </div>
  );
};

export default App;