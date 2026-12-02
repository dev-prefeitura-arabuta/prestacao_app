import React, { useState } from 'react';
import { ActivityIndicator, Alert, FlatList, Linking, RefreshControl, Text, TouchableOpacity, View } from 'react-native';
import { FontAwesome5 } from '@expo/vector-icons';
import { PendingPersonItem, PendingPersonRow, apiGetPendingByUser, apiRemindWhatsapp, isAuthError, isNetworkError } from '../../api';
import { EmptyState } from '../../components/ui';
import { useScreenData } from '../../hooks/useScreenData';
import { styles } from '../../theme/styles';
import { errorMessage, padItem } from '../../utils/format';

const STATUS_LABEL: Record<string, { text: string; color: string }> = {
  pendente: { text: 'Pendente', color: '#475569' },
  rejeitado: { text: 'Rejeitado', color: '#b91c1c' },
  prazo_vencido: { text: 'Prazo vencido', color: '#c2410c' },
};

/**
 * Mesma regra da mensagem de cobrança (PendingByUserService::reminderText no servidor):
 * rejeitado sempre precisa de documento novo; com anexo e não rejeitado só falta clicar em "Enviar".
 */
function needsAttachment(it: PendingPersonItem): boolean {
  return !it.has_files || it.status === 'rejeitado';
}

const GROUPS = [
  { key: 'attach', title: 'FALTA ANEXAR DOCUMENTOS', icon: 'paperclip', color: '#b45309', match: needsAttachment },
  {
    key: 'submit',
    title: 'JÁ ANEXOU, FALTA CLICAR EM "ENVIAR"',
    icon: 'paper-plane',
    color: '#1d4ed8',
    match: (it: PendingPersonItem) => !needsAttachment(it),
  },
] as const;

/** Painel de pendências por pessoa, com cobrança agrupada no WhatsApp. */
export function PendingByUserScreen({
  token,
  readOnly = false,
  onOpenItem,
}: {
  token: string;
  /** Visualizador: só consulta, sem cobrança no WhatsApp. */
  readOnly?: boolean;
  onOpenItem: (accountabilityId: number, itemNumber: number) => void;
}) {
  const { data, loading, reload } = useScreenData<PendingPersonRow[]>(() => apiGetPendingByUser(token), []);
  const [remindingId, setRemindingId] = useState<number | null>(null);

  async function remind(row: PendingPersonRow) {
    setRemindingId(row.user.id);
    try {
      // Uma única mensagem com todas as pendências da pessoa (registrada no histórico da 1ª prestação)
      const res = await apiRemindWhatsapp(token, row.items[0].accountability_id, {
        user_id: row.user.id,
        custom_message: row.reminder_text,
      });
      if (res.sent_via_api) {
        Alert.alert('Cobrança enviada', res.message);
      } else if (res.wa_url) {
        await Linking.openURL(res.wa_url);
      } else {
        Alert.alert('Atenção', res.message);
      }
    } catch (e: unknown) {
      if (isAuthError(e)) return; // sessão expirada: o App já voltou ao login
      Alert.alert('Atenção', isNetworkError(e) ? 'Sem conexão. Tente quando estiver online.' : errorMessage(e, 'Não foi possível cobrar.'));
    } finally {
      setRemindingId(null);
    }
  }

  return (
    <FlatList
      data={data}
      keyExtractor={(row) => String(row.user.id)}
      contentContainerStyle={{ padding: 14 }}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={reload} />}
      ListHeaderComponent={<Text style={styles.menuSectionLabel}>PESSOAS COM PENDÊNCIAS ({data.length})</Text>}
      ListEmptyComponent={
        loading ? undefined : (
          <EmptyState icon="user-check" title="Sem pendências" text="Ninguém com pendências nas prestações em andamento." />
        )
      }
      renderItem={({ item: row }) => (
        <View style={styles.accCard}>
          <View style={styles.itemTop}>
            <Text style={styles.accTitle}>{row.user.name}</Text>
            {row.overdue_count > 0 ? (
              <Text style={{ color: '#c2410c', fontWeight: '800', fontSize: 12 }}>{row.overdue_count} atrasado(s)</Text>
            ) : null}
          </View>
          <Text style={[styles.accMeta, { marginBottom: 6 }]}>{row.items.length} item(ns) pendente(s)</Text>

          {GROUPS.map((group) => {
            const items = row.items.filter(group.match);
            if (items.length === 0) return null;
            return (
              <View key={group.key} style={{ marginTop: 6 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 4 }}>
                  <FontAwesome5 name={group.icon} size={11} color={group.color} />
                  <Text style={{ fontSize: 11, fontWeight: '800', color: group.color }}>
                    {group.title} ({items.length})
                  </Text>
                </View>
                {items.map((it) => {
                  const st = STATUS_LABEL[it.status] || STATUS_LABEL.pendente;
                  return (
                    <TouchableOpacity
                      key={`${it.accountability_id}-${it.item_number}`}
                      onPress={() => onOpenItem(it.accountability_id, it.item_number)}
                      style={{ paddingVertical: 6, borderTopWidth: 1, borderTopColor: '#f1f5f9' }}
                    >
                      <Text style={{ fontSize: 12, color: '#0f172a' }} numberOfLines={1}>
                        <Text style={{ fontWeight: '800' }}>Item {padItem(it.item_number)}</Text> • {it.accountability_title}
                      </Text>
                      <Text style={{ fontSize: 11, color: st.color }}>
                        {st.text}
                        {it.status === 'rejeitado' ? ' • precisa corrigir' : ''}
                        {it.deadline ? ` • prazo ${it.deadline}` : ''}
                      </Text>
                    </TouchableOpacity>
                  );
                })}
              </View>
            );
          })}

          {!readOnly && <TouchableOpacity
            style={[styles.waSmallPillBtn, { alignSelf: 'flex-start', marginTop: 10 }, !row.user.has_whatsapp && { opacity: 0.5 }]}
            disabled={!row.user.has_whatsapp || remindingId !== null}
            onPress={() => remind(row)}
          >
            {remindingId === row.user.id ? (
              <ActivityIndicator size="small" color="#ffffff" />
            ) : (
              <>
                <FontAwesome5 name="whatsapp" size={13} color="#ffffff" />
                <Text style={styles.waSmallPillText}>{row.user.has_whatsapp ? 'Cobrar tudo no WhatsApp' : 'Sem WhatsApp cadastrado'}</Text>
              </>
            )}
          </TouchableOpacity>}
        </View>
      )}
    />
  );
}
