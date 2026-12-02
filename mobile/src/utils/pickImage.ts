import { Alert, Linking, Platform } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';

export type ImageSource = 'camera' | 'gallery';

/** Posição GPS do aparelho no momento da foto. */
export interface PhotoLocation {
  latitude: number;
  longitude: number;
  /** Precisão em metros (quando o GPS informa). */
  accuracy: number | null;
  /** Hora da foto no relógio do aparelho (ISO 8601 com fuso), carimbada na imagem pelo servidor. */
  capturedAt?: string;
  /** Endereço aproximado (só quando há internet no momento da foto). */
  address?: string;
}

export interface PickedImage {
  uri: string;
  fileName?: string | null;
  mimeType?: string;
  ext: 'jpg' | 'png' | 'webp';
  /** Presente nas fotos tiradas pela câmera com `requireLocation`. */
  location?: PhotoLocation;
}

export interface PickImageOptions extends ImagePicker.ImagePickerOptions {
  /** Foto da câmera precisa ser geolocalizada: sem GPS, a foto não é aceita. */
  requireLocation?: boolean;
}

/** Leitura antiga (ex.: GPS sem sinal dentro de prédio) só serve se for recente. */
const LAST_KNOWN_MAX_AGE_MS = 5 * 60 * 1000;
const FIX_TIMEOUT_MS = 20000;

function toPhotoLocation(pos: Location.LocationObject): PhotoLocation {
  return {
    latitude: pos.coords.latitude,
    longitude: pos.coords.longitude,
    accuracy: pos.coords.accuracy != null ? Math.round(pos.coords.accuracy) : null,
  };
}

/** Pede permissão de localização e confere se o GPS está ligado. */
async function ensureLocationReady(): Promise<boolean> {
  const perm = await Location.requestForegroundPermissionsAsync();
  if (!perm.granted) {
    Alert.alert(
      'Localização necessária',
      'As fotos precisam ser geolocalizadas. Permita o acesso à localização para fotografar.',
      perm.canAskAgain
        ? [{ text: 'OK' }]
        : [
            { text: 'Cancelar', style: 'cancel' },
            { text: 'Abrir configurações', onPress: () => Linking.openSettings() },
          ]
    );
    return false;
  }
  if (!(await Location.hasServicesEnabledAsync())) {
    Alert.alert('GPS desligado', 'Ligue a localização (GPS) do celular para fotografar.');
    return false;
  }
  return true;
}

/** Posição atual; se o GPS não responder a tempo, usa a última leitura recente. */
async function readLocation(): Promise<PhotoLocation | null> {
  try {
    const pos = await Promise.race([
      Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High }),
      new Promise<null>((resolve) => setTimeout(() => resolve(null), FIX_TIMEOUT_MS)),
    ]);
    if (pos) return toPhotoLocation(pos);
  } catch {
    // cai para a última posição conhecida
  }
  try {
    const last = await Location.getLastKnownPositionAsync({ maxAge: LAST_KNOWN_MAX_AGE_MS });
    return last ? toPhotoLocation(last) : null;
  } catch {
    return null;
  }
}

const GEOCODE_TIMEOUT_MS = 4000;

/** Data/hora local com o fuso do aparelho, ex.: 2026-12-02T11:14:05-03:00. */
function localIsoString(d: Date): string {
  const pad = (n: number) => String(Math.floor(Math.abs(n))).padStart(2, '0');
  const offset = -d.getTimezoneOffset();
  const sign = offset >= 0 ? '+' : '-';
  return (
    `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` +
    `T${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}` +
    `${sign}${pad(offset / 60)}:${pad(offset % 60)}`
  );
}

/** Endereço da posição (geocodificação do próprio celular); sem internet, fica sem endereço. */
async function readAddress(loc: PhotoLocation): Promise<string | undefined> {
  if (Platform.OS === 'web') return undefined;
  try {
    const results = await Promise.race([
      Location.reverseGeocodeAsync({ latitude: loc.latitude, longitude: loc.longitude }),
      new Promise<null>((resolve) => setTimeout(() => resolve(null), GEOCODE_TIMEOUT_MS)),
    ]);
    const a = results?.[0];
    if (!a) return undefined;
    const street = [a.street, a.streetNumber].filter(Boolean).join(', ');
    const city = [a.city || a.subregion, a.region].filter(Boolean).join(' - ');
    const text = [street, a.district, city, a.postalCode].filter(Boolean).join(', ');
    return text || a.formattedAddress || undefined;
  } catch {
    return undefined;
  }
}

/**
 * Pede permissão (câmera ou galeria), abre o seletor e devolve a imagem escolhida.
 * Retorna null se o usuário negar a permissão ou cancelar.
 */
export async function pickImage(
  source: ImageSource,
  options: PickImageOptions,
  cameraDeniedMessage: string
): Promise<PickedImage | null> {
  const { requireLocation, ...pickerOptions } = options;
  const withLocation = source === 'camera' && !!requireLocation;

  if (source === 'camera') {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) {
      Alert.alert('Permissão necessária', cameraDeniedMessage);
      return null;
    }
    // Checa a localização antes de abrir a câmera, para o usuário não perder a foto depois
    if (withLocation && !(await ensureLocationReady())) return null;
  } else {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      Alert.alert('Permissão necessária', 'Permita o acesso à galeria para escolher uma foto.');
      return null;
    }
  }

  // O GPS já vai buscando a posição enquanto o usuário enquadra a foto
  const locationPromise = withLocation ? readLocation() : null;

  const opts: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], ...pickerOptions };
  const result =
    source === 'camera'
      ? await ImagePicker.launchCameraAsync(opts)
      : await ImagePicker.launchImageLibraryAsync(opts);

  if (result.canceled || !result.assets?.length) return null;
  const capturedAt = localIsoString(new Date());
  const asset = result.assets[0];
  const ext = asset.mimeType === 'image/png' ? 'png' : asset.mimeType === 'image/webp' ? 'webp' : 'jpg';
  const picked: PickedImage = { uri: asset.uri, fileName: asset.fileName, mimeType: asset.mimeType, ext };

  if (locationPromise) {
    const location = await locationPromise;
    if (!location) {
      Alert.alert(
        'Sem localização',
        'Não foi possível obter a localização do GPS, e a foto precisa ser geolocalizada. Vá para um local aberto e tente novamente.'
      );
      return null;
    }
    picked.location = { ...location, capturedAt, address: await readAddress(location) };
  }

  return picked;
}
