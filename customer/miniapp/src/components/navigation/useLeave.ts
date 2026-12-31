import { useNavigate } from 'react-router-dom';
import { useIsOpen } from '../../hooks/useIsOpen';

// Leaving a page that has done its job: back to where it was opened from, or, opened by its own address, to `parent`. Does
// nothing once the page is gone: an answer that comes after the person went back must not take them back once more.
export function useLeave(parent: string): () => void {
  const navigate = useNavigate();
  const open = useIsOpen();
  return () => {
    if (!open.current) return;
    void ((window.history.state?.idx ?? 0) > 0 ? navigate(-1) : navigate(parent, { replace: true }));
  };
}
