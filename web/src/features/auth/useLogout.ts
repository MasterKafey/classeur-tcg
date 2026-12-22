import { useNavigate } from 'react-router-dom';
import { useSession } from './useSession';

/** Logs out, then sends the user to the login page whatever the outcome. */
export function useLogout(): () => void {
  const { logout } = useSession();
  const navigate = useNavigate();
  return () => void logout().finally(() => navigate('/connexion'));
}
