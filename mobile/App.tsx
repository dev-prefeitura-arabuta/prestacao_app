import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, BackHandler, Image, Text, TouchableOpacity, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import {
  AccountabilityDetail,
  AdminNotificationItem,
  DEFAULT_API_URL,
  MobileUser,
  Sphere,
  apiGetAccountabilityDetail,
  apiGetMe,
  apiLogout,
  clearSession,
  getApiUrl,
  getStoredSession,
  isAuthError,
  loadStoredSphere,
  saveWaRetryQueue,
  setSphere as saveSphere,
  setUnauthorizedHandler,
} from './src/api';
import { AppHeader } from './src/components/AppHeader';
import { BottomNav } from './src/components/BottomNav';
import { SISTEMA_LOGO_IMG } from './src/components/Brand';
import { NotificationsModal } from './src/components/NotificationsModal';
import { useAdminNotifications } from './src/hooks/useAdminNotifications';
import { useUploadQueue } from './src/hooks/useUploadQueue';
import { useWaRetryQueue } from './src/hooks/useWaRetryQueue';
import { clearScreenCache, loadWithCache } from './src/offline/screenCache';
import { clearPendingUploads } from './src/offline/uploadQueue';
import { AppScreen, USER_SCREENS } from './src/navigation/types';
import { AccountabilitiesScreen } from './src/screens/accountability/AccountabilitiesScreen';
import { AccountabilityDetailScreen } from './src/screens/accountability/AccountabilityDetailScreen';
import { AnnualHistoryScreen } from './src/screens/admin/AnnualHistoryScreen';
import { AuditScreen } from './src/screens/admin/AuditScreen';
import { MenuScreen } from './src/screens/admin/MenuScreen';
import { PendingByUserScreen } from './src/screens/admin/PendingByUserScreen';
import { ReviewQueueScreen } from './src/screens/admin/ReviewQueueScreen';
import { SettingsScreen } from './src/screens/admin/SettingsScreen';
import { UsersScreen } from './src/screens/admin/UsersScreen';
import { AuthFlow } from './src/screens/auth/AuthFlow';
import { DeveloperHomeScreen } from './src/screens/DeveloperHomeScreen';
import { ProfileScreen } from './src/screens/ProfileScreen';
import { COLORS } from './src/theme/colors';
import { styles } from './src/theme/styles';
import { errorMessage } from './src/utils/format';

function homeScreenFor(user: MobileUser): AppScreen {
  if (user.is_developer) return 'profile';
  return user.role === 'admin' || user.role === 'viewer' ? 'menu' : 'accountabilities';
}

export default function App() {
  return (
    <SafeAreaProvider>
      <AppContent />
    </SafeAreaProvider>
  );
}

/** Tela "pai" de cada tela para o botão voltar do Android (null = tela inicial, sai do app). */
function parentScreen(screen: AppScreen, isAdmin: boolean, readOnly: boolean): AppScreen | null {
  if (!isAdmin) return screen === 'profile' ? 'accountabilities' : null;
  if (screen === 'menu') return null;
  if (readOnly) return 'menu';
  if (screen === 'profile' || screen === 'users') return 'settings';
  return 'menu';
}

/** Telas cujo conteúdo depende da esfera (mostram o seletor Estadual/Federal). */
const SPHERE_SCREENS: AppScreen[] = ['menu', 'accountabilities', 'review', 'pending_people', 'annual_history', 'audit'];

function AppContent() {
  const [booting, setBooting] = useState(true);
  const [apiUrl, setApiUrl] = useState(DEFAULT_API_URL);
  const [token, setToken] = useState<string | null>(null);
  // Token da sessão atual, lido pelo tratamento global de 401 (fora do ciclo de render)
  const tokenRef = useRef<string | null>(null);
  const [user, setUser] = useState<MobileUser | null>(null);
  const [loginEmail, setLoginEmail] = useState('');

  // Navegação (menu mobile no lugar da sidebar do desktop)
  const [screen, setScreen] = useState<AppScreen>('menu');
  const [historyYear, setHistoryYear] = useState<string | null>(null);
  const [detail, setDetail] = useState<AccountabilityDetail | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailOfflineSince, setDetailOfflineSince] = useState<string | null>(null);
  // Item a abrir direto ao entrar no detalhe (vindo de "Para avaliar" ou "Pendências")
  const [detailInitialItem, setDetailInitialItem] = useState<number | null>(null);
  const [notifModalOpen, setNotifModalOpen] = useState(false);
  // Esfera ativa (Estadual/Federal): vai em todas as chamadas à API
  const [sphere, setSphereState] = useState<Sphere>('estadual');

  // A conta de desenvolvedor é admin no servidor, mas no app não usa a área de negócio
  const isDeveloper = !!user?.is_developer;
  // Visualizador: navega pelas telas do administrador, mas sem nenhum botão de alteração
  // (o servidor também recusa qualquer gravação dele).
  const readOnly = user?.role === 'viewer' && !isDeveloper;
  const isAdmin = (user?.role === 'admin' || readOnly) && !isDeveloper;
  const isFullAdmin = isAdmin && !readOnly;
  const [devProfileOpen, setDevProfileOpen] = useState(false);
  const wa = useWaRetryQueue(token, user?.id ?? null, isFullAdmin);
  // Sininho: admin recebe atividades; usuário comum recebe as cobranças de pendência/atraso
  const hasBell = !!user && !isDeveloper;
  const notif = useAdminNotifications(token, hasBell);
  // Quando um anexo da fila offline chega ao servidor, atualiza a prestação aberta
  const detailIdRef = useRef<number | null>(null);
  useEffect(() => {
    detailIdRef.current = detail?.id ?? null;
  }, [detail]);
  const uploads = useUploadQueue(token, user?.id ?? null, () => {
    if (detailIdRef.current !== null) openDetail(detailIdRef.current, true);
  });

  useEffect(() => {
    (async () => {
      setApiUrl(await getApiUrl());
      setSphereState(await loadStoredSphere());
      const session = await getStoredSession();
      if (session) {
        tokenRef.current = session.token;
        setToken(session.token);
        setUser(session.user);
        setScreen(homeScreenFor(session.user));
        // Atualiza os dados salvos (ex.: a conta virou desenvolvedor depois do último login)
        apiGetMe(session.token)
          .then((fresh) => {
            setUser(fresh);
            setScreen(homeScreenFor(fresh));
          })
          .catch(() => {});
      }
      setBooting(false);
    })();
  }, []);

  // Usuário comum só acessa Prestações e Meu Perfil
  useEffect(() => {
    if (user && !isAdmin && !isDeveloper && !USER_SCREENS.includes(screen)) {
      setScreen('accountabilities');
    }
    // Visualizador não tem cadastros nem configurações
    if (readOnly && (screen === 'users' || screen === 'settings')) {
      setScreen('menu');
    }
  }, [user, isAdmin, isDeveloper, readOnly, screen]);

  // Botão voltar do Android. O detalhe da prestação, a edição de usuário e o fluxo de login
  // registram os próprios handlers (o último registrado tem prioridade); modais usam onRequestClose.
  // O handler é registrado uma única vez (no boot) para ficar abaixo dos handlers das telas internas;
  // a ref mantém a lógica com o estado atual.
  const backRef = useRef<() => boolean>(() => false);
  useEffect(() => {
    backRef.current = () => {
      if (!user || detail) return false;
      if (isDeveloper) {
        if (!devProfileOpen) return false;
        setDevProfileOpen(false);
        return true;
      }
      const parent = parentScreen(screen, isAdmin, readOnly);
      if (!parent) return false;
      navigateTo(parent);
      return true;
    };
  });
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => backRef.current());
    return () => sub.remove();
  }, []);

  // Sessão expirada/revogada (401 em qualquer chamada autenticada): volta ao login com aviso.
  // Mantém a fila de anexos e a fila de cobranças (são por usuário) para quando entrar de novo.
  const sessionExpiredRef = useRef<(expiredToken: string) => void>(() => {});
  useEffect(() => {
    sessionExpiredRef.current = (expiredToken: string) => {
      // Ignora respostas atrasadas de uma sessão que já foi encerrada
      if (!tokenRef.current || expiredToken !== tokenRef.current) return;
      tokenRef.current = null;
      if (user) setLoginEmail(user.email);
      endSession();
      Alert.alert('Sessão expirada', 'Sua sessão expirou ou foi encerrada (por exemplo, após troca de senha). Entre novamente.');
    };
  });
  useEffect(() => {
    setUnauthorizedHandler((t) => sessionExpiredRef.current(t));
    return () => setUnauthorizedHandler(null);
  }, []);

  function handleLoggedIn(newToken: string, newUser: MobileUser) {
    tokenRef.current = newToken;
    setToken(newToken);
    setUser(newUser);
    setScreen(homeScreenFor(newUser));
  }

  async function handleLogout() {
    const waiting = uploads.items.length;
    if (waiting > 0) {
      Alert.alert(
        'Anexos aguardando envio',
        `Há ${waiting} anexo(s) salvos no aparelho que ainda não chegaram ao servidor. Se mantiver, eles serão enviados quando você entrar de novo com esta conta.`,
        [
          { text: 'Cancelar', style: 'cancel' },
          { text: 'Manter e sair', onPress: () => doLogout(false) },
          { text: 'Descartar e sair', style: 'destructive', onPress: () => doLogout(true) },
        ]
      );
      return;
    }
    Alert.alert('Sair da conta', 'Deseja realmente sair?', [
      { text: 'Cancelar', style: 'cancel' },
      { text: 'Sair', style: 'destructive', onPress: () => doLogout(false) },
    ]);
  }

  async function doLogout(discardUploads: boolean) {
    const oldToken = token;
    tokenRef.current = null;
    if (discardUploads && user) await clearPendingUploads(user.id);
    // Cobranças WhatsApp pendentes não sobrevivem ao logout (SEC-13)
    if (user) await saveWaRetryQueue(user.id, []).catch(() => {});
    // Revoga o token no servidor sem travar a saída (offline: ignora após 5 s)
    if (oldToken) apiLogout(oldToken);
    await endSession();
  }

  /** Limpa a sessão local e volta à tela de login. */
  async function endSession() {
    clearScreenCache();
    await clearSession();
    setToken(null);
    setUser(null);
    setDevProfileOpen(false);
    setDetail(null);
    setScreen('menu');
  }

  async function changeSphere(next: Sphere) {
    await saveSphere(next);
    setSphereState(next);
    // O ano escolhido no Histórico Anual pode não existir na outra esfera
    setHistoryYear(null);
  }

  async function openItem(accountabilityId: number, itemNumber: number) {
    setDetailInitialItem(itemNumber);
    await openDetail(accountabilityId);
  }

  async function openDetail(id: number, silent = false) {
    if (!token || !user) return;
    setDetailLoading(true);
    try {
      const res = await loadWithCache(user.id, `detail_${id}`, () => apiGetAccountabilityDetail(token, id));
      setDetail(res.data);
      setDetailOfflineSince(res.offlineSince);
    } catch (e: unknown) {
      if (!silent) {
        setDetailInitialItem(null);
        if (!isAuthError(e)) Alert.alert('Erro', errorMessage(e, 'Erro ao abrir prestação.'));
      }
    } finally {
      setDetailLoading(false);
    }
  }

  function navigateTo(target: AppScreen, year: string | null = null) {
    setDetail(null);
    setDetailInitialItem(null);
    setHistoryYear(year);
    setScreen(!isAdmin && !USER_SCREENS.includes(target) ? 'accountabilities' : target);
  }

  async function handleOpenNotification(it: AdminNotificationItem) {
    notif.markRead(it);
    setNotifModalOpen(false);
    if (it.accountability_id) {
      await openDetail(it.accountability_id);
    }
  }

  if (booting) {
    return (
      <SafeAreaView style={styles.center}>
        <Image source={SISTEMA_LOGO_IMG} style={{ width: 220, height: 110, resizeMode: 'contain', marginBottom: 18 }} />
        <ActivityIndicator size="large" color={COLORS.orange} />
      </SafeAreaView>
    );
  }

  if (!token || !user) {
    return <AuthFlow apiUrl={apiUrl} email={loginEmail} onEmailChange={setLoginEmail} onLoggedIn={handleLoggedIn} />;
  }

  // Conta de desenvolvedor: só o próprio perfil (logs e configurações ficam no painel web)
  if (isDeveloper) {
    return (
      <SafeAreaView style={styles.container} edges={['left', 'right', 'bottom']}>
        <StatusBar style="light" />
        <AppHeader title={devProfileOpen ? 'Meu Perfil' : 'Desenvolvedor'} userName={user.name} />
        <View style={{ flex: 1 }}>
          {devProfileOpen ? (
            <ProfileScreen
              token={token}
              user={user}
              apiUrl={apiUrl}
              isAdmin={false}
              onUserUpdated={setUser}
              onBack={() => setDevProfileOpen(false)}
            />
          ) : (
            <DeveloperHomeScreen
              user={user}
              apiUrl={apiUrl}
              onOpenProfile={() => setDevProfileOpen(true)}
              onLogout={handleLogout}
            />
          )}
        </View>
        {devProfileOpen && (
          <TouchableOpacity
            style={{ padding: 14, alignItems: 'center', borderTopWidth: 1, borderTopColor: '#e2e8f0', backgroundColor: '#ffffff' }}
            onPress={() => setDevProfileOpen(false)}
          >
            <Text style={{ color: COLORS.shieldBlue, fontWeight: '800' }}>← Voltar</Text>
          </TouchableOpacity>
        )}
      </SafeAreaView>
    );
  }

  if (detail) {
    return (
      <AccountabilityDetailScreen
        detail={detail}
        token={token}
        apiUrl={apiUrl}
        isAdmin={isAdmin}
        readOnly={readOnly}
        loading={detailLoading}
        offlineSince={detailOfflineSince}
        uploads={uploads}
        userId={user.id}
        wa={wa}
        onReload={() => openDetail(detail.id)}
        initialItemNumber={detailInitialItem}
        onClose={() => {
          setDetail(null);
          setDetailInitialItem(null);
        }}
        onSubmitted={() => setDetail(null)}
        onDuplicated={() => navigateTo('accountabilities')}
      />
    );
  }

  const SCREEN_TITLES: Record<AppScreen, string> = {
    menu: 'Menu Principal',
    accountabilities: 'Prestações de Contas',
    review: 'Para Avaliar',
    pending_people: 'Pendências por Pessoa',
    annual_history: historyYear ? `Histórico Anual — ${historyYear}` : 'Histórico Anual',
    audit: 'Histórico de Auditoria',
    users: 'Usuários e Permissões',
    settings: 'Configurações',
    profile: 'Meu Perfil',
  };

  function renderScreen() {
    if (!token || !user) return null;
    switch (screen) {
      case 'accountabilities':
        return (
          <AccountabilitiesScreen
            token={token}
            isAdmin={isAdmin}
            readOnly={readOnly}
            userId={user.id}
            uploads={uploads}
            wa={wa}
            openingDetail={detailLoading}
            onOpenDetail={openDetail}
          />
        );
      case 'profile':
        return (
          <ProfileScreen
            token={token}
            user={user}
            apiUrl={apiUrl}
            isAdmin={isAdmin}
            onUserUpdated={setUser}
            onBack={() => navigateTo(readOnly ? 'menu' : 'settings')}
          />
        );
    }
    if (!isAdmin) return null;
    switch (screen) {
      case 'menu':
        return <MenuScreen token={token} onNavigate={navigateTo} />;
      case 'annual_history':
        return (
          <AnnualHistoryScreen token={token} year={historyYear} openingDetail={detailLoading} onOpenDetail={openDetail} />
        );
      case 'audit':
        return <AuditScreen token={token} />;
      case 'review':
        return <ReviewQueueScreen token={token} opening={detailLoading} onOpenItem={openItem} />;
      case 'pending_people':
        return <PendingByUserScreen token={token} readOnly={readOnly} onOpenItem={openItem} />;
      case 'users':
        return isFullAdmin ? <UsersScreen token={token} onBack={() => navigateTo('settings')} /> : null;
      case 'settings':
        return isFullAdmin ? <SettingsScreen onNavigate={navigateTo} /> : null;
    }
    return null;
  }

  return (
    <SafeAreaView style={styles.container} edges={['left', 'right']}>
      <StatusBar style="light" />
      <AppHeader
        title={SCREEN_TITLES[screen]}
        userName={user.name}
        bell={
          hasBell
            ? {
                enabled: notif.enabled,
                unread: notif.unread,
                onPress: () => {
                  setNotifModalOpen(true);
                  notif.refresh();
                },
              }
            : undefined
        }
        sphere={SPHERE_SCREENS.includes(screen) ? { value: sphere, onChange: changeSphere } : undefined}
      />

      {/* key: ao trocar a esfera, a tela é recriada e recarrega os dados */}
      <View key={sphere} style={{ flex: 1 }}>
        {renderScreen()}
      </View>

      <BottomNav screen={screen} isAdmin={isAdmin} readOnly={readOnly} onNavigate={navigateTo} onLogout={handleLogout} />

      {hasBell && (
        <NotificationsModal
          visible={notifModalOpen}
          onClose={() => setNotifModalOpen(false)}
          notif={notif}
          canToggle={isAdmin}
          onOpenItem={handleOpenNotification}
        />
      )}
    </SafeAreaView>
  );
}
