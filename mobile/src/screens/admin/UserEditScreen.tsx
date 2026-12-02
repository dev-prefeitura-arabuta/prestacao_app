import React, { useState } from 'react';
import { Alert, ScrollView, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { FontAwesome5 } from '@expo/vector-icons';
import { EditableUserDetail, SPHERES, Sphere, UserRole, apiUpdateUser } from '../../api';
import { BackLink, ChecklistPicker, PrimaryButton } from '../../components/ui';
import { COLORS } from '../../theme/colors';
import { styles } from '../../theme/styles';
import { errorMessage, isMobilePhone } from '../../utils/format';

type Role = UserRole;

function RoleToggle({ value, onChange }: { value: Role; onChange: (r: Role) => void }) {
  const options: Array<{ role: Role; icon: string; label: string; activeStyle: object }> = [
    { role: 'user', icon: 'user', label: 'Usuário', activeStyle: styles.roleToggleBtnActive },
    { role: 'admin', icon: 'user-shield', label: 'Administrador', activeStyle: styles.roleToggleBtnActiveAdmin },
    { role: 'viewer', icon: 'eye', label: 'Visualizador', activeStyle: styles.roleToggleBtnActive },
  ];
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
      {options.map((o) => {
        const active = value === o.role;
        return (
          <TouchableOpacity
            key={o.role}
            style={[styles.roleToggleBtn, active && o.activeStyle]}
            onPress={() => onChange(o.role)}
          >
            <FontAwesome5 name={o.icon} size={13} color={active ? '#ffffff' : COLORS.muted} />
            <Text style={[styles.roleToggleText, active && styles.roleToggleTextActive]}>{o.label}</Text>
          </TouchableOpacity>
        );
      })}
    </View>
  );
}

type CatalogItem = { item_number: number; title: string };

/** Formulário de edição de usuário + permissões por item do checklist de cada esfera. */
export function UserEditScreen({
  token,
  user,
  onBack,
  onSaved,
}: {
  token: string;
  user: EditableUserDetail;
  onBack: () => void;
  onSaved: () => void;
}) {
  const [name, setName] = useState(user.name || '');
  const [email, setEmail] = useState(user.email || '');
  const [whatsapp, setWhatsapp] = useState(user.whatsapp || '');
  const [role, setRole] = useState<Role>(user.role === 'admin' || user.role === 'viewer' ? user.role : 'user');
  const [password, setPassword] = useState('');
  // Servidor antigo (sem esferas) só manda a lista do Estadual
  const catalogs: Partial<Record<Sphere, CatalogItem[]>> = user.catalogs ?? { estadual: user.all_items };
  const spheres = SPHERES.filter((s) => catalogs[s.value] !== undefined);
  const [allowedBySphere, setAllowedBySphere] = useState<Partial<Record<Sphere, number[]>>>(
    user.allowed_items_by_sphere ?? { estadual: user.allowed_items || [] }
  );
  const [permSphere, setPermSphere] = useState<Sphere>('estadual');
  const allowedItems = allowedBySphere[permSphere] ?? [];
  const permCatalog = catalogs[permSphere] ?? [];
  const setAllowedItems = (items: number[]) => setAllowedBySphere((prev) => ({ ...prev, [permSphere]: items }));
  const [saving, setSaving] = useState(false);

  async function handleSave() {
    if (name.trim().length < 3) {
      Alert.alert('Atenção', 'O nome deve ter pelo menos 3 caracteres.');
      return;
    }
    if (!email.trim() || !email.includes('@')) {
      Alert.alert('Atenção', 'Informe um e-mail válido.');
      return;
    }
    if (!isMobilePhone(whatsapp)) {
      Alert.alert('Atenção', 'O WhatsApp (celular) é obrigatório. Informe com DDD, ex: (49) 99999-9999.');
      return;
    }
    if (password.length > 0 && password.length < 6) {
      Alert.alert('Atenção', 'A nova senha deve ter pelo menos 6 caracteres.');
      return;
    }
    setSaving(true);
    try {
      const msg = await apiUpdateUser(token, user.id, {
        name: name.trim(),
        email: email.trim(),
        whatsapp: whatsapp.trim(),
        role,
        password: password || undefined,
        allowed_items: allowedBySphere,
      });
      Alert.alert('Sucesso', msg);
      onSaved();
    } catch (e: unknown) {
      Alert.alert('Erro', errorMessage(e, 'Não foi possível salvar o usuário.'));
    } finally {
      setSaving(false);
    }
  }

  return (
    <ScrollView contentContainerStyle={styles.profileScroll} keyboardShouldPersistTaps="handled">
      <BackLink label="← Voltar para Usuários" onPress={onBack} />

      <Text style={styles.profileSectionTitle}>EDITAR USUÁRIO #{user.id}</Text>

      <Text style={styles.label}>Nome completo</Text>
      <TextInput
        style={styles.input}
        value={name}
        onChangeText={setName}
        placeholder="Nome completo"
        placeholderTextColor="#94a3b8"
      />

      <Text style={[styles.label, { marginTop: 12 }]}>E-mail</Text>
      <TextInput
        style={styles.input}
        value={email}
        onChangeText={setEmail}
        keyboardType="email-address"
        autoCapitalize="none"
        autoCorrect={false}
        placeholder="usuario@email.com"
        placeholderTextColor="#94a3b8"
      />

      <Text style={[styles.label, { marginTop: 12 }]}>WhatsApp (celular) *</Text>
      <TextInput
        style={styles.input}
        value={whatsapp}
        onChangeText={setWhatsapp}
        keyboardType="phone-pad"
        placeholder="Ex: (49) 99999-9999"
        placeholderTextColor="#94a3b8"
      />

      <Text style={[styles.label, { marginTop: 12 }]}>Nova senha (opcional)</Text>
      <TextInput
        style={styles.input}
        value={password}
        onChangeText={setPassword}
        secureTextEntry
        placeholder="Deixe em branco para manter a atual"
        placeholderTextColor="#94a3b8"
      />

      <Text style={[styles.label, { marginTop: 14 }]}>Perfil de acesso</Text>
      {user.is_primary_admin ? (
        <View
          style={{
            flexDirection: 'row',
            alignItems: 'center',
            gap: 8,
            padding: 12,
            borderRadius: 9,
            backgroundColor: '#f1f5f9',
            borderWidth: 1,
            borderColor: '#e2e8f0',
          }}
        >
          <FontAwesome5 name="lock" size={13} color={COLORS.muted} />
          <Text style={{ flex: 1, fontSize: 13, color: '#334155' }}>
            <Text style={{ fontWeight: '800' }}>Administrador (principal)</Text> — sempre será administrador.
          </Text>
        </View>
      ) : (
        <RoleToggle value={role} onChange={setRole} />
      )}

      <View style={styles.profileDivider} />

      <Text style={styles.profileSectionTitle}>
        PERMISSÕES DE ITENS ({allowedItems.length}/{permCatalog.length})
      </Text>

      {role === 'user' && spheres.length > 1 && (
        <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
          {spheres.map((s) => {
            const active = s.value === permSphere;
            const count = (allowedBySphere[s.value] ?? []).length;
            return (
              <TouchableOpacity
                key={s.value}
                style={[styles.roleToggleBtn, { flex: 1, justifyContent: 'center' }, active && styles.roleToggleBtnActive]}
                onPress={() => setPermSphere(s.value)}
              >
                <Text style={[styles.roleToggleText, active && styles.roleToggleTextActive]}>
                  {s.label} ({count})
                </Text>
              </TouchableOpacity>
            );
          })}
        </View>
      )}

      {role === 'admin' || role === 'viewer' ? (
        <View style={styles.submitPendingBanner}>
          <FontAwesome5 name={role === 'viewer' ? 'eye' : 'shield-alt'} size={15} color={COLORS.shieldBlue} />
          <Text style={styles.submitPendingText}>
            {role === 'viewer'
              ? 'O Visualizador vê todas as prestações e documentos como o administrador, mas não cria, edita, exclui, anexa nem avalia nada.'
              : 'Administradores têm acesso automático a todos os itens do checklist.'}
          </Text>
        </View>
      ) : (
        <ChecklistPicker
          key={permSphere}
          items={permCatalog}
          selected={allowedItems}
          onChange={setAllowedItems}
          iconSize={17}
          quickButtonsMarginBottom={12}
        />
      )}

      <PrimaryButton label="Salvar Usuário e Permissões" loading={saving} onPress={handleSave} style={{ marginTop: 22 }} />
    </ScrollView>
  );
}
