import { Alert, Platform, ToastAndroid } from 'react-native';

/**
 * Confirmação rápida de sucesso. No Android usa um toast (não interrompe o fluxo,
 * ex.: fotografar vários documentos seguidos); nas demais plataformas, um alerta.
 */
export function notifySuccess(title: string, message: string) {
  if (Platform.OS === 'android') {
    ToastAndroid.show(message, ToastAndroid.SHORT);
    return;
  }
  Alert.alert(title, message);
}
