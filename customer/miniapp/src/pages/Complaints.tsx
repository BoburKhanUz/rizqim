import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Headset, MessageSquare, MessageSquareWarning } from 'lucide-react';
import { isAxiosError } from 'axios';
import { ComplaintStatusBadge } from '../features/complaints/ComplaintStatusBadge';
import { CustomerComplaints } from '../features/complaints/CustomerComplaints';
import { useComplaints } from '../features/complaints/useComplaints';
import { useStatusLabel } from '../features/complaints/useStatusLabel';
import api from '../services/api';
import { hapticFeedback } from '../lib/telegram';
import { showAlert } from '../lib/dialogs';
import { getApiErrorMessage } from '../lib/apiError';
import { formatDateTime, formatOrderCode } from '../lib/format';
import { useLanguageStore, type TranslationKey } from '../store/languageStore';
import { useAuthStore } from '../store/authStore';
import { Button, Card, EmptyState, InlineError, PageHeader, Section, cx } from '../components/ui';
import type { ApiResponse, Complaint } from '../types';

// The statuses the store may still answer in (ComplaintController::reply): the first answer, or a corrected one
const ANSWERABLE: readonly string[] = ['pending', 'owner_replied'];

// Round X2 (audit S4): POST /complaints/{id}/reply answers 409 `complaint_not_open` with the complaint's status once the
// customer took it to RIZQIM or support closed it. The status when the failure is that refusal, else null
function notOpenStatus(error: unknown): string | null {
  if (!isAxiosError(error) || error.response?.status !== 409) return null;
  const data = (error.response.data as { data?: unknown } | undefined)?.data;
  if (typeof data !== 'object' || data === null || (data as { reason?: unknown }).reason !== 'complaint_not_open') return null;
  const status = (data as { status?: unknown }).status;
  return typeof status === 'string' && status !== '' ? status : 'closed';
}

const FIELD =
  'w-full rounded-control border border-line bg-surface-2 px-3 py-2.5 text-headline text-fg focus:border-brand focus:outline-none';

function FromRizqim({ title, text }: { title: string; text: string }) {
  return (
    <div className="flex flex-col gap-1 rounded-control bg-brand-soft p-3 text-brand-soft-fg">
      <span className="flex items-center gap-1 text-caption font-bold">
        <Headset aria-hidden="true" className="size-3.5" />
        {title}
      </span>
      <p className="select-text whitespace-pre-line break-words text-footnote">{text}</p>
    </div>
  );
}

function ComplaintsSkeleton() {
  return (
    <div className="flex flex-col gap-3 animate-pulse" aria-hidden="true">
      {[1, 2].map((n) => (
        <Card key={n} className="flex flex-col gap-3">
          <div className="flex justify-between gap-3">
            <div className="flex flex-col gap-2">
              <div className="h-3 w-16 rounded-control bg-surface-2" />
              <div className="h-4 w-28 rounded-control bg-surface-2" />
            </div>
            <div className="h-6 w-24 rounded-full bg-surface-2" />
          </div>
          <div className="h-14 rounded-control bg-surface-2" />
        </Card>
      ))}
    </div>
  );
}

// The customer's complaints and the form to send one; the owner and the manager read and answer them here.
export default function Complaints() {
  const role = useAuthStore((state) => state.user?.role);
  return role === 'owner' || role === 'manager' ? <StaffComplaints /> : <CustomerComplaints />;
}

function StaffComplaints() {
  const { language, t } = useLanguageStore();
  const queryClient = useQueryClient();
  const statusLabel = useStatusLabel();

  const [replyText, setReplyText] = useState<Record<number, string>>({});

  const { data: complaints = [], isLoading: loadingComplaints, isError: complaintsFailed, refetch: refetchComplaints, isRefetching: refetchingComplaints } = useComplaints();

  const replyComplaint = useMutation({
    mutationFn: async ({ id, reply }: { id: number; reply: string }) => {
      const res = await api.post<ApiResponse<Complaint>>(`/complaints/${id}/reply`, { reply });
      return res.data;
    },
    onSuccess: (_, variables) => {
      hapticFeedback('success');
      setReplyText((prev) => ({ ...prev, [variables.id]: '' }));
      void queryClient.invalidateQueries({ queryKey: ['complaints'] });
      void showAlert(t('complaintReplySaved'));
    },
    onError: (err, variables) => {
      hapticFeedback('rigid');
      const status = notOpenStatus(err);
      if (status !== null) {
        // The complaint moved on under the form: show it as the server has it now (at once from the refusal, then the
        // list as it is) and say which status that is
        queryClient.setQueryData<Complaint[]>(['complaints'], (current) =>
          current?.map((entry) => (entry.id === variables.id ? { ...entry, status: status as Complaint['status'] } : entry)));
        void queryClient.invalidateQueries({ queryKey: ['complaints'] });
        void showAlert(t('complaintNotOpen', { status: statusLabel(status) }));
        return;
      }
      void showAlert(getApiErrorMessage(err) || t('genericError'));
    },
  });

  return (
    <div className="flex flex-col gap-5 px-4 pb-4 pt-2">
      <PageHeader
        title={t('complaintsTitleStaff')}
        subtitle={t('complaintsSubtitleStaff')}
        back
      />

      <Section title={t('complaintListStaff')}>
        {loadingComplaints ? (
          <ComplaintsSkeleton />
        ) : complaintsFailed && complaints.length === 0 ? (
          <InlineError retrying={refetchingComplaints} onRetry={() => void refetchComplaints()} />
        ) : complaints.length === 0 ? (
          <EmptyState
            icon={MessageSquareWarning}
            title={t('complaintsEmptyTitle')}
            text={t('complaintsEmptyStaff')}
            className="py-8"
          />
        ) : (
          <div className="flex flex-col gap-3">
            {complaints.map((complaint) => {
              const reply = replyText[complaint.id] ?? '';
              const support = complaint.replies ?? [];
              return (
                <Card key={complaint.id} className="flex flex-col gap-3">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 flex-col gap-0.5">
                      <span className="select-text text-footnote font-bold text-fg-muted">
                        {complaint.order?.short_code ? formatOrderCode(complaint.order) : `#${complaint.order_id}`}
                        <span className="font-normal"> · {formatDateTime(complaint.created_at, language)}</span>
                      </span>
                      <span className="text-body font-bold text-fg">{t(`complaintType_${complaint.type}` as TranslationKey)}</span>
                    </div>
                    <ComplaintStatusBadge status={complaint.status} />
                  </div>

                  <p className="select-text break-words rounded-control bg-surface-2 p-3 text-footnote text-fg">{complaint.description}</p>

                  {complaint.reply ? (
                    <div className="flex flex-col gap-1 rounded-control bg-info-soft p-3 text-info-soft-fg">
                      <span className="flex items-center gap-1 text-caption font-bold">
                        <MessageSquare aria-hidden="true" className="size-3.5" />
                        {t('complaintReplyBy')}
                      </span>
                      <p className="select-text break-words text-footnote">{complaint.reply}</p>
                    </div>
                  ) : !ANSWERABLE.includes(complaint.status) ? (
                    <p role="status" data-testid={`complaint-not-open-${complaint.id}`} className="border-t border-line pt-3 text-footnote text-fg-muted">
                      {t('complaintNotOpen', { status: statusLabel(complaint.status) })}
                    </p>
                  ) : (
                    <div className="flex flex-col gap-2 border-t border-line pt-3">
                      <textarea
                        rows={2}
                        aria-label={t('complaintReplyPlaceholder')}
                        value={reply}
                        onChange={(e) => setReplyText((prev) => ({ ...prev, [complaint.id]: e.target.value }))}
                        placeholder={t('complaintReplyPlaceholder')}
                        className={cx(FIELD, 'resize-none')}
                      />
                      <Button
                        icon={CheckCircle2}
                        className="self-end"
                        loading={replyComplaint.isPending && replyComplaint.variables?.id === complaint.id}
                        disabled={replyComplaint.isPending}
                        onClick={() => {
                          if (!reply.trim()) return;
                          replyComplaint.mutate({ id: complaint.id, reply: reply.trim() });
                        }}
                      >
                        {t('complaintReplySend')}
                      </Button>
                    </div>
                  )}

                  {/* What RIZQIM's support answered, and how it closed the complaint */}
                  {support.map((entry) => (
                    <FromRizqim key={entry.id} title={t('complaintReplyRizqim')} text={entry.body} />
                  ))}
                  {complaint.resolution_comment && <FromRizqim title={t('complaintResolution')} text={complaint.resolution_comment} />}
                </Card>
              );
            })}
          </div>
        )}
      </Section>
    </div>
  );
}
