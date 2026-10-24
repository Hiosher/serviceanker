/**
 * Stellt sicher, dass Pflichtfeld-Sternchen in allen <label>-Elementen
 * der Anwendung einheitlich rot (--danger) gerendert werden.
 */
export function initRequiredLabels() {
    const walker = document.createTreeWalker(
        document.body,
        NodeFilter.SHOW_TEXT,
        {
            acceptNode(node) {
                if (
                    node.parentElement &&
                    node.parentElement.closest('label') &&
                    node.nodeValue &&
                    node.nodeValue.includes('*')
                ) {
                    if (
                        node.parentElement.classList.contains('text-danger') ||
                        node.parentElement.classList.contains('required-star')
                    ) {
                        return NodeFilter.FILTER_REJECT;
                    }
                    return NodeFilter.FILTER_ACCEPT;
                }
                return NodeFilter.FILTER_SKIP;
            },
        }
    );

    const nodesToReplace = [];
    while (walker.nextNode()) {
        nodesToReplace.push(walker.currentNode);
    }

    nodesToReplace.forEach((node) => {
        const parts = node.nodeValue.split('*');
        const fragment = document.createDocumentFragment();
        parts.forEach((part, index) => {
            if (part) {
                fragment.appendChild(document.createTextNode(part));
            }
            if (index < parts.length - 1) {
                const star = document.createElement('span');
                star.className = 'text-danger required-star';
                star.setAttribute('aria-hidden', 'true');
                star.textContent = '*';
                fragment.appendChild(star);
            }
        });
        if (node.parentNode) {
            node.parentNode.replaceChild(fragment, node);
        }
    });
}
