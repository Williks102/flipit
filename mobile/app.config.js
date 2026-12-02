const fs = require('node:fs');
const path = require('node:path');

/**
 * Complète app.json : le fichier google-services.json (clé Firebase du projet Android) n'est pas versionné
 * par défaut ; s'il est présent à la racine de mobile/, l'application est construite avec les notifications push.
 */
module.exports = ({ config }) => {
  const googleServices = path.join(__dirname, 'google-services.json');
  if (!fs.existsSync(googleServices)) return config;
  return { ...config, android: { ...config.android, googleServicesFile: './google-services.json' } };
};
