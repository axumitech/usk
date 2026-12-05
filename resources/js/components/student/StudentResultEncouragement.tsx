import { ArrowRight, FileText, Mountain, Volume2, VolumeX } from 'lucide-react';
import { useEffect, useId, useLayoutEffect, useRef, useState, type CSSProperties } from 'react';
import '../../../css/student-result-encouragement.css';

const universityName = 'Université Simon Kimbangu';
const crestUrl = '/assets/usk/logo.png';

type EncouragementProps = {
    studentName: string;
    yearLabel?: string;
    facultyName?: string;
    /** Last day an appeal can be filed, already formatted for display. */
    appealDeadline?: string | null;
    canAppeal: boolean;
    onAppeal: () => void;
    onViewResults: () => void;
};

type SoundState = 'idle' | 'playing' | 'blocked' | 'unavailable';

const soundLabels: Record<SoundState, string> = {
    idle: 'Écouter la fanfare',
    playing: 'Couper le son',
    blocked: 'Activer le son',
    unavailable: 'Son indisponible',
};

// Sparks rising from the bottom of the stage, spread deterministically.
const sparks = Array.from({ length: 28 }, (_, index) => {
    return {
        '--spark-left': `${(index * 37) % 100}%`,
        '--spark-delay': `${(index % 7) * 0.45}s`,
        '--spark-duration': `${5.2 + (index % 5) * 0.7}s`,
        '--spark-size': `${4 + (index % 3) * 2}px`,
    } as CSSProperties;
});

/**
 * A short rising brass fanfare, synthesised so that no audio file is needed:
 * a pick-up triplet, a held tonic, then a climb that ends a step higher — "you will get there".
 */
const melody: [number, number, number][] = [
    // [frequency in Hz, start in s, duration in s]
    [196.0, 0.0, 0.16],
    [261.63, 0.18, 0.16],
    [329.63, 0.36, 0.16],
    [392.0, 0.54, 0.7],
    [349.23, 1.3, 0.22],
    [392.0, 1.54, 0.22],
    [440.0, 1.78, 0.22],
    [523.25, 2.02, 1.3],
];
const harmony: [number, number, number][] = [
    [261.63, 0.54, 0.7],
    [293.66, 1.3, 0.7],
    [329.63, 2.02, 1.3],
    [392.0, 2.02, 1.3],
];

function playFanfare(context: AudioContext) {
    const master = context.createGain();
    master.gain.value = 0.22;
    const filter = context.createBiquadFilter();
    filter.type = 'lowpass';
    filter.frequency.value = 1900;
    filter.connect(master);
    master.connect(context.destination);
    const start = context.currentTime + 0.05;

    const brass = (frequency: number, at: number, length: number, level: number) => {
        for (const detune of [-6, 6]) {
            const oscillator = context.createOscillator();
            const envelope = context.createGain();
            oscillator.type = 'sawtooth';
            oscillator.frequency.value = frequency;
            oscillator.detune.value = detune;
            envelope.gain.setValueAtTime(0, start + at);
            envelope.gain.linearRampToValueAtTime(level, start + at + 0.04);
            envelope.gain.setValueAtTime(level * 0.82, start + at + Math.max(0.05, length - 0.08));
            envelope.gain.exponentialRampToValueAtTime(0.0001, start + at + length + 0.18);
            oscillator.connect(envelope).connect(filter);
            oscillator.start(start + at);
            oscillator.stop(start + at + length + 0.25);
        }
    };
    const drum = (at: number) => {
        const oscillator = context.createOscillator();
        const envelope = context.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(110, start + at);
        oscillator.frequency.exponentialRampToValueAtTime(48, start + at + 0.35);
        envelope.gain.setValueAtTime(0.9, start + at);
        envelope.gain.exponentialRampToValueAtTime(0.0001, start + at + 0.45);
        oscillator.connect(envelope).connect(master);
        oscillator.start(start + at);
        oscillator.stop(start + at + 0.5);
    };

    for (const [frequency, at, length] of melody) brass(frequency, at, length, 0.5);
    for (const [frequency, at, length] of harmony) brass(frequency, at, length, 0.26);
    for (const at of [0.54, 1.3, 2.02]) drum(at);

    return start + 3.6 - context.currentTime;
}

export default function StudentResultEncouragement({
    studentName,
    yearLabel,
    facultyName,
    appealDeadline,
    canAppeal,
    onAppeal,
    onViewResults,
}: EncouragementProps) {
    const titleId = useId();
    const messageId = useId();
    const name = studentName.trim();
    const firstName = name.split(/\s+/)[0] ?? '';
    const dialog = useRef<HTMLDialogElement>(null);
    const entry = useRef<HTMLButtonElement>(null);
    const audio = useRef<AudioContext | null>(null);
    const stopTimer = useRef<number | undefined>(undefined);
    const [soundState, setSoundState] = useState<SoundState>('idle');

    function stopSound() {
        window.clearTimeout(stopTimer.current);
        const context = audio.current;
        audio.current = null;
        void context?.close().catch(() => {});
        setSoundState((state) => (state === 'playing' ? 'idle' : state));
    }

    async function startSound() {
        const Context = window.AudioContext ?? (window as Window & { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
        if (!Context) {
            setSoundState('unavailable');
            return;
        }
        stopSound();
        const context = new Context();
        audio.current = context;
        try {
            if (context.state === 'suspended') await context.resume();
        } catch {
            // Resuming without a user gesture is refused by most browsers.
        }
        if (audio.current !== context) return;
        if (context.state !== 'running') {
            void context.close().catch(() => {});
            audio.current = null;
            setSoundState('blocked');
            return;
        }
        const seconds = playFanfare(context);
        setSoundState('playing');
        stopTimer.current = window.setTimeout(stopSound, seconds * 1000);
    }

    useLayoutEffect(() => {
        const stage = dialog.current;
        if (!stage) return;
        const previousOverflow = document.body.style.overflow;
        stage.showModal();
        document.body.style.overflow = 'hidden';
        entry.current?.focus({ preventScroll: true });

        return () => {
            stage.close();
            document.body.style.overflow = previousOverflow;
        };
    }, []);

    useEffect(() => {
        void startSound();
        return stopSound;
        // The fanfare plays once when the scene opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    function leave(next: () => void) {
        stopSound();
        next();
    }

    return (
        <dialog
            ref={dialog}
            className="student-result-encouragement"
            aria-labelledby={titleId}
            aria-describedby={messageId}
            onCancel={(event) => {
                event.preventDefault();
                leave(onViewResults);
            }}
        >
            <div className="result-encouragement-stage" data-sound={soundState}>
                <div className="result-encouragement-sun" aria-hidden="true" />
                <div className="result-encouragement-sparks" aria-hidden="true">
                    {sparks.map((style, index) => (
                        <i key={index} style={style} />
                    ))}
                </div>
                <svg className="result-encouragement-path" viewBox="0 0 600 220" aria-hidden="true" preserveAspectRatio="none">
                    <path d="M0 210 L120 150 L190 175 L300 90 L370 125 L470 40 L600 10" />
                </svg>
                <header className="result-encouragement-header">
                    <div className="result-encouragement-brand">
                        <img src={crestUrl} width={52} height={52} alt="" />
                        <div>
                            <strong>{universityName}</strong>
                            {facultyName && <span>{facultyName}</span>}
                        </div>
                    </div>
                    <button
                        className="result-encouragement-sound"
                        type="button"
                        disabled={soundState === 'unavailable'}
                        onClick={() => (soundState === 'playing' ? stopSound() : void startSound())}
                    >
                        {soundState === 'playing' ? <VolumeX size={19} aria-hidden="true" /> : <Volume2 size={19} aria-hidden="true" />}
                        {soundLabels[soundState]}
                    </button>
                </header>
                <div className="result-encouragement-content">
                    <div className="result-encouragement-emblem" aria-hidden="true">
                        <Mountain size={46} />
                    </div>
                    <h2 id={titleId} className="result-encouragement-title">
                        Ce n’est pas perdu{firstName ? `, ${firstName}` : ''} !
                    </h2>
                    <p id={messageId} className="result-encouragement-message">
                        Le jury n’a pas validé cette fois. Ce résultat n’est pas une fin : vous pouvez encore agir.
                    </p>
                    {yearLabel && <p className="result-encouragement-year">{yearLabel}</p>}
                    <ol className="result-encouragement-steps">
                        <li style={{ '--step': 0 } as CSSProperties}>
                            <strong>Regardez vos notes UE par UE</strong> pour savoir précisément ce qui reste à valider.
                        </li>
                        <li style={{ '--step': 1 } as CSSProperties}>
                            {canAppeal ? (
                                <>
                                    <strong>Une note vous semble erronée ?</strong> Déposez un recours
                                    {appealDeadline ? ` avant le ${appealDeadline}` : ''}.
                                </>
                            ) : (
                                <>
                                    <strong>Une question sur une note ?</strong> Le délai de recours est clos : adressez-vous au secrétariat de votre
                                    faculté.
                                </>
                            )}
                        </li>
                        <li style={{ '--step': 2 } as CSSProperties}>
                            <strong>Préparez la suite</strong> avec vos enseignants : chaque UE acquise reste acquise.
                        </li>
                    </ol>
                    <div className="result-encouragement-actions">
                        {canAppeal ? (
                            <>
                                <button ref={entry} className="result-encouragement-primary" type="button" onClick={() => leave(onAppeal)}>
                                    <FileText size={20} aria-hidden="true" /> Préparer mon recours
                                </button>
                                <button className="result-encouragement-secondary" type="button" onClick={() => leave(onViewResults)}>
                                    Voir mes résultats <ArrowRight size={19} aria-hidden="true" />
                                </button>
                            </>
                        ) : (
                            <button ref={entry} className="result-encouragement-primary" type="button" onClick={() => leave(onViewResults)}>
                                Voir mes résultats <ArrowRight size={20} aria-hidden="true" />
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </dialog>
    );
}
