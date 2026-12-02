import { useEffect, useState } from 'react';
import { Alert } from 'react-native';
import {
  PendingWaReminder,
  WA_MAX_ATTEMPTS,
  enqueueWaReminder,
  flushWaRetryQueue,
  getWaRetryQueue,
  saveWaRetryQueue,
} from '../api';

export interface WaQueueState {
  queue: PendingWaReminder[];
  enqueue: (item: Omit<PendingWaReminder, 'id' | 'created_at' | 'attempts'>) => Promise<PendingWaReminder[]>;
  flushing: boolean;
  flush: (silent?: boolean) => Promise<void>;
  clear: () => Promise<void>;
}

const AUTO_RETRY_MS = 45000;

/**
 * Fila local (AsyncStorage, uma por usuário) de cobranças de WhatsApp que não foram entregues.
 * Enquanto houver itens e o usuário for admin, tenta reenviar automaticamente a cada 45s,
 * até WA_MAX_ATTEMPTS tentativas por cobrança. Se o servidor informar que o envio automático
 * está desligado (409 whatsapp_disabled), a fila é descartada.
 */
export function useWaRetryQueue(token: string | null, userId: number | null, isAdmin: boolean): WaQueueState {
  // A fila guardada vale só para o dono (troca de conta mostra a fila da nova conta)
  const [stored, setStored] = useState<{ owner: number | null; items: PendingWaReminder[] }>({ owner: null, items: [] });
  const queue = stored.owner !== null && stored.owner === userId ? stored.items : [];
  const setQueue = (items: PendingWaReminder[]) => setStored({ owner: userId, items });
  const [flushing, setFlushing] = useState(false);

  useEffect(() => {
    if (userId === null) return;
    let cancelled = false;
    getWaRetryQueue(userId)
      .then((items) => {
        if (!cancelled) setStored({ owner: userId, items });
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [userId]);

  useEffect(() => {
    if (!token || userId === null || !isAdmin || queue.length === 0) return;
    const timer = setInterval(() => {
      flushWaRetryQueue(token, userId)
        .then((res) => setStored({ owner: userId, items: res.queue }))
        .catch(() => {});
    }, AUTO_RETRY_MS);
    return () => clearInterval(timer);
  }, [token, userId, isAdmin, queue.length]);

  async function enqueue(item: Omit<PendingWaReminder, 'id' | 'created_at' | 'attempts'>) {
    if (userId === null) return queue;
    const next = await enqueueWaReminder(userId, item);
    setQueue(next);
    return next;
  }

  async function flush(silent = false) {
    if (!token || userId === null || flushing) return;
    setFlushing(true);
    try {
      const res = await flushWaRetryQueue(token, userId);
      setQueue(res.queue);
      if (silent) return;
      if (res.disabled) {
        Alert.alert(
          'WhatsApp automático desativado',
          'O envio automático pelo WhatsApp está desligado no servidor. As cobranças em cache foram descartadas.'
        );
        return;
      }
      const droppedNote =
        res.dropped > 0 ? `\n\n${res.dropped} cobrança(s) descartada(s) após ${WA_MAX_ATTEMPTS} tentativas ou recusa do servidor.` : '';
      if (res.sent > 0 && res.remaining === 0) {
        Alert.alert('Pacote Enviado!', `${res.sent} cobrança(s) enviada(s) e cache limpo.${droppedNote}`);
      } else if (res.sent > 0) {
        Alert.alert(
          'Envio Parcial',
          `${res.sent} cobrança(s) enviada(s) e ${res.remaining} ainda aguardando o WhatsApp voltar.${droppedNote}`
        );
      } else if (res.remaining > 0) {
        Alert.alert(
          'WhatsApp ainda indisponível',
          `${res.remaining} cobrança(s) mantida(s) em cache para nova tentativa.${droppedNote}`
        );
      } else if (res.dropped > 0) {
        Alert.alert('Cobranças descartadas', droppedNote.trim());
      }
    } finally {
      setFlushing(false);
    }
  }

  async function clear() {
    if (userId !== null) await saveWaRetryQueue(userId, []);
    setQueue([]);
  }

  return { queue, enqueue, flushing, flush, clear };
}
