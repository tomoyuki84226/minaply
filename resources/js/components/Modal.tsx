import { useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

type ModalProps = {
    children: ReactNode;
    isOpen: boolean;
    onClose: () => void;
    title: ReactNode;
    closeOnBackdrop?: boolean;
    className?: string;
};

const focusableSelector = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export default function Modal({
    children,
    isOpen,
    onClose,
    title,
    closeOnBackdrop = true,
    className
}: ModalProps) {
    const contentRef = useRef<HTMLElement>(null);
    const onCloseRef = useRef(onClose);
    const titleId = useId();
    const modalClassName = className ? `content ${className}` : 'content';

    onCloseRef.current = onClose;

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        const previousOverflow = document.body.style.overflow;
        const content = contentRef.current;
        const focusableElements = () =>
            content ? Array.from(content.querySelectorAll<HTMLElement>(focusableSelector)) : [];

        document.body.style.overflow = 'hidden';

        const animationFrame = window.requestAnimationFrame(() => {
            const [firstFocusableElement] = focusableElements();
            (firstFocusableElement ?? content)?.focus();
        });

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                onCloseRef.current();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const elements = focusableElements();

            if (elements.length === 0) {
                event.preventDefault();
                content?.focus();
                return;
            }

            const firstElement = elements[0];
            const lastElement = elements[elements.length - 1];

            if (event.shiftKey && document.activeElement === firstElement) {
                event.preventDefault();
                lastElement.focus();
            } else if (!event.shiftKey && document.activeElement === lastElement) {
                event.preventDefault();
                firstElement.focus();
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => {
            window.cancelAnimationFrame(animationFrame);
            document.removeEventListener('keydown', handleKeyDown);
            document.body.style.overflow = previousOverflow;
            opener?.focus();
        };
    }, [isOpen]);

    if (!isOpen) {
        return null;
    }

    return createPortal(
        <div
            className="modal"
            role="presentation"
            onMouseDown={(event) => {
                if (closeOnBackdrop && event.target === event.currentTarget) {
                    onClose();
                }
            }}
        >
            <section
                ref={contentRef}
                className={modalClassName}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                tabIndex={-1}
            >
                <header className="header">
                    <h2 id={titleId} className="title">
                        {title}
                    </h2>
                    <button className="close" type="button" aria-label="閉じる" onClick={onClose}>
                        ✕
                    </button>
                </header>
                <div className="body">{children}</div>
            </section>
        </div>,
        document.body,
    );
}
