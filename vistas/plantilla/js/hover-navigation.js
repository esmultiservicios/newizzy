// Shared opening and dismissal delays for pointer navigation.
const izzyHoverNavigation = (() => {
    const capable = matchMedia('(any-hover: hover)');
    return {
        isMouse: event => capable.matches && event.pointerType === 'mouse',
        schedule() {
            let opening;
            let closing;
            return {
                cancelOpen() { clearTimeout(opening); },
                cancelClose() { clearTimeout(closing); },
                cancel() { this.cancelOpen(); this.cancelClose(); },
                open(action) { this.cancel(); opening = setTimeout(action, 125); },
                close(action) { this.cancel(); closing = setTimeout(action, 300); }
            };
        }
    };
})();
