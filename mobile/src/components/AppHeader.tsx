import React from 'react';
import { Text, TouchableOpacity, View } from 'react-native';
import { FontAwesome5 } from '@expo/vector-icons';
import { SPHERES, Sphere } from '../api';
import { COLORS } from '../theme/colors';
import { styles } from '../theme/styles';
import { useHeaderTopPadding } from '../theme/insets';
import { BrandShieldIcon } from './Brand';

/** Seletor Estadual/Federal (como o da sidebar do painel web). */
function SphereToggle({ value, onChange }: { value: Sphere; onChange: (s: Sphere) => void }) {
  return (
    <View
      style={{
        flexDirection: 'row',
        marginTop: 12,
        padding: 3,
        borderRadius: 10,
        backgroundColor: 'rgba(255,255,255,0.12)',
        borderWidth: 1,
        borderColor: 'rgba(255,255,255,0.22)',
      }}
      accessibilityRole="radiogroup"
    >
      {SPHERES.map((s) => {
        const active = s.value === value;
        return (
          <TouchableOpacity
            key={s.value}
            style={{
              flex: 1,
              alignItems: 'center',
              paddingVertical: 7,
              borderRadius: 8,
              backgroundColor: active ? COLORS.orangeBright : 'transparent',
            }}
            onPress={() => !active && onChange(s.value)}
            accessibilityRole="radio"
            accessibilityState={{ selected: active }}
            accessibilityLabel={`Esfera ${s.label}`}
          >
            <Text style={{ color: active ? '#ffffff' : '#cbd5e1', fontWeight: '800', fontSize: 13 }}>{s.label}</Text>
          </TouchableOpacity>
        );
      })}
    </View>
  );
}

/** Cabeçalho azul das telas autenticadas, com o sininho de notificações (admin) e o seletor de esfera. */
export function AppHeader({
  title,
  userName,
  bell,
  sphere,
}: {
  title: string;
  userName: string;
  bell?: { enabled: boolean; unread: number; onPress: () => void };
  sphere?: { value: Sphere; onChange: (s: Sphere) => void };
}) {
  const paddingTop = useHeaderTopPadding();
  return (
    <View style={[styles.header, { paddingTop }]}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 }}>
          <BrandShieldIcon size={30} />
          <View style={{ flex: 1 }}>
            <Text style={styles.headerTitle} numberOfLines={1}>
              {title}
            </Text>
            <Text style={styles.headerSub}>Olá, {userName}</Text>
          </View>
        </View>

        {bell && (
          <TouchableOpacity
            style={styles.notifBellBtn}
            onPress={bell.onPress}
            accessibilityRole="button"
            accessibilityLabel={
              bell.enabled && bell.unread > 0 ? `Notificações, ${bell.unread} não lida(s)` : 'Notificações'
            }
          >
            <FontAwesome5
              name={bell.enabled ? 'bell' : 'bell-slash'}
              size={18}
              color={bell.enabled ? '#ffffff' : '#94a3b8'}
            />
            {bell.enabled && bell.unread > 0 && (
              <View style={styles.notifBadge}>
                <Text style={styles.notifBadgeText}>{bell.unread > 99 ? '99+' : String(bell.unread)}</Text>
              </View>
            )}
          </TouchableOpacity>
        )}
      </View>

      {sphere && <SphereToggle value={sphere.value} onChange={sphere.onChange} />}
    </View>
  );
}
