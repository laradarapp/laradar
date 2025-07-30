import { ref } from 'vue';

let confirmationModalRef = null;

export function setConfirmationModalRef(ref) {
    confirmationModalRef = ref;
}

export function useConfirmation() {
    const confirm = async (type, title, description, confirmText, onConfirm = null) => {
        if (!confirmationModalRef) {
            console.error('Confirmation modal not initialized. Make sure to set it up in your layout.');
            return false;
        }

        const options = {
            type,
            title,
            description,
            confirmText,
            onConfirm
        };

        if (onConfirm && typeof onConfirm === 'function') {
            confirmationModalRef.show(options);
            return;
        }

        return confirmationModalRef.show(options);
    };

    return {
        confirm
    };
}
