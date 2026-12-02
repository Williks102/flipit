import { Platform } from 'react-native';

import { api } from './api';

/**
 * Notifications push (Android, via Firebase Cloud Messaging). Rien ne s'exécute sur le web ni sans Firebase :
 * toute erreur est avalée, l'application fonctionne simplement sans notifications.
 */
export const isPushSupported = Platform.OS === 'android';

/** Chargé à la demande : le module natif n'existe pas sur le web. */
export function loadNotifications(): typeof import('expo-notifications') | null {
  if (!isPushSupported) return null;
  try {
    return require('expo-notifications') as typeof import('expo-notifications');
  } catch {
    return null;
  }
}

let currentToken: string | null = null;

/** Demande l'autorisation, puis enregistre le jeton de ce téléphone auprès de l'API. Renvoie le jeton ou null. */
export async function registerForPush(): Promise<string | null> {
  const Notifications = loadNotifications();
  if (!Notifications) return null;

  try {
    // Android 8+ : le canal doit exister avant la première notification
    await Notifications.setNotificationChannelAsync('default', {
      name: 'Messages et commandes',
      importance: Notifications.AndroidImportance.MAX,
      vibrationPattern: [0, 250, 250, 250],
      lightColor: '#FF6B00',
    });

    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') {
      ({ status } = await Notifications.requestPermissionsAsync());
    }
    if (status !== 'granted') return null;

    const { data } = await Notifications.getDevicePushTokenAsync();
    if (typeof data !== 'string' || !data) return null;

    await sendToken(data);
    return data;
  } catch {
    // Firebase non configuré dans cette version de l'application, ou réseau coupé : pas de notifications
    return null;
  }
}

export async function sendToken(token: string): Promise<void> {
  currentToken = token;
  await api('/devices', { method: 'POST', body: { token, platform: 'android' } });
}

/** À appeler avant la déconnexion : ce téléphone ne doit plus recevoir les notifications de ce compte. */
export async function unregisterPush(): Promise<void> {
  if (!currentToken) return;
  const token = currentToken;
  currentToken = null;
  try {
    await api('/devices', { method: 'DELETE', body: { token } });
  } catch {
    // hors ligne : le serveur oubliera ce jeton au prochain compte qui l'enregistre
  }
}
