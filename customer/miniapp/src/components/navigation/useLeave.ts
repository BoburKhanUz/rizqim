import { useNavigate } from 'react-router-dom';

// Leaving a page that has done its job: back to where it was opened from, or, opened by its own address, to `parent`.
export function useLeave(parent: string): () => void {
  const navigate = useNavigate();
  return () => void ((window.history.state?.idx ?? 0) > 0 ? navigate(-1) : navigate(parent, { replace: true }));
}
