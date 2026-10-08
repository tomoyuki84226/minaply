const logWindowWidthInEm = (): void => {
    const rootFontSize = Number.parseFloat(getComputedStyle(document.documentElement).fontSize);
    const windowWidthInEm = window.innerWidth / rootFontSize;

    console.log(`Window width: ${windowWidthInEm.toFixed(2)}em`);
};

export const startWindowWidthLogger = (): void => {
    logWindowWidthInEm();
    window.addEventListener('resize', logWindowWidthInEm);
};
