import { useSafeAreaInsets } from 'react-native-safe-area-context';

/**
 * Espaço superior dos cabeçalhos: altura real da barra de status/notch + respiro.
 * Com o edge-to-edge do Android o app desenha por trás das barras do sistema, então
 * o valor vem dos insets do aparelho (e não de um número fixo).
 */
export function useHeaderTopPadding(extra = 14) {
  return useSafeAreaInsets().top + extra;
}

/** Espaço inferior para não ficar atrás da barra de gestos / botões do Android. */
export function useBottomInset(min = 0) {
  return Math.max(useSafeAreaInsets().bottom, min);
}
