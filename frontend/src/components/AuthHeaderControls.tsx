import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useOptionalAuth } from '../auth';
import { Button } from './ui';

export interface AuthHeaderControlsProps {
  variant: 'desktop' | 'mobile';
  onAfterLogout?: () => void;
}

export function AuthHeaderControls({ variant, onAfterLogout }: AuthHeaderControlsProps) {
  const auth = useOptionalAuth();
  const navigate = useNavigate();
  const [isLoggingOut, setIsLoggingOut] = useState(false);

  if (!auth || !auth.isAuthenticated || !auth.user) {
    return null;
  }

  const handleLogout = async () => {
    if (isLoggingOut) {
      return;
    }

    setIsLoggingOut(true);

    try {
      await auth.logout();
      onAfterLogout?.();
      navigate('/login', { replace: true });
    } finally {
      setIsLoggingOut(false);
    }
  };

  if (variant === 'mobile') {
    return (
      <div className="app-auth-mobile">
        <div className="app-auth-mobile__identity">
          <span className="app-auth-user__name">{auth.user.name}</span>
          <span className="app-auth-mobile__email">{auth.user.email}</span>
          {auth.user.role === 'admin' && <span className="app-auth-user__badge">Admin</span>}
        </div>
        <Button
          variant="secondary"
          size="sm"
          fullWidth
          loading={isLoggingOut}
          onClick={() => void handleLogout()}
        >
          Wyloguj się
        </Button>
      </div>
    );
  }

  return (
    <div className="app-auth-desktop">
      <div className="app-auth-user">
        <span className="app-auth-user__name">{auth.user.name}</span>
        {auth.user.role === 'admin' && <span className="app-auth-user__badge">Admin</span>}
      </div>
      <Button
        variant="secondary"
        size="sm"
        loading={isLoggingOut}
        onClick={() => void handleLogout()}
      >
        Wyloguj
      </Button>
    </div>
  );
}
