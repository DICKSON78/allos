import type { Assessment } from '@/components/office/recruitment';
import { FileLinks, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

/** What the department found: the score against the pass mark, the words and the files. */
export function AssessmentResult({ assessment: a }: { assessment: Assessment }) {
    const score = a.score ?? 0;

    return (
        <div className="space-y-3">
            <p className="flex flex-wrap items-center gap-2.5">
                <strong className="text-2xl font-semibold tabular-nums">{score}%</strong>
                {a.result && <Status value={a.result} />}
                <span className="text-xs text-(--o-muted)">{t('Pass mark :mark%', { mark: a.pass_mark })}</span>
            </p>
            <div className="relative h-2 rounded-full bg-(--o-tint)">
                <div className="h-full rounded-full bg-(--o-primary)" style={{ width: `${score}%` }} />
                <span className="absolute -top-1 h-4 w-0.5 bg-(--o-text)" style={{ left: `${a.pass_mark}%` }} />
            </div>
            {a.comment && <p className="break-words whitespace-pre-line">{a.comment}</p>}
            {a.files.length > 0 && <p className="flex flex-wrap gap-3"><FileLinks files={a.files} /></p>}
            <p className="text-xs text-(--o-muted)">{[a.submitted_by, a.department, formatDateTime(a.submitted_at)].filter(Boolean).join(' · ')}</p>
        </div>
    );
}
