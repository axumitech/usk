import { showToast } from '@/components/admin/toast';
import Swal, { SweetAlertOptions, SweetAlertResult } from 'sweetalert2';

// Configuration par défaut pour les options communes
const defaultOptions: SweetAlertOptions = {
    confirmButtonColor: '#073e32',
    cancelButtonColor: '#5b6658',
    confirmButtonText: 'Confirmer',
    cancelButtonText: 'Annuler',
    reverseButtons: true,
    focusConfirm: false,
    focusCancel: true,
};


// Interface pour les méthodes Alert
interface AlertMethods {
    success: (message: string, title?: string) => void;
    error: (message: string, title?: string) => void;
    warning: (message: string, title?: string) => void;
    info: (message: string, title?: string) => void;
    modal: {
        success: (message: string, title?: string) => Promise<SweetAlertResult>;
        error: (message: string, title?: string) => Promise<SweetAlertResult>;
        warning: (message: string, title?: string) => Promise<SweetAlertResult>;
        info: (message: string, title?: string) => Promise<SweetAlertResult>;
    };
    confirm: (message: string, title?: string) => Promise<SweetAlertResult>;
    deleteConfirm: (message?: string, title?: string) => Promise<boolean>;
    loading: (message?: string) => void;
    close: () => void;
}

// Fonctions utilitaires
export const Alert: AlertMethods = {
    // Notifications : le toast unique de l'application (succès, info, attention, erreur).
    success: (message: string, title?: string) => showToast(message, 'success', title),
    error: (message: string, title?: string) => showToast(message, 'error', title),
    warning: (message: string, title?: string) => showToast(message, 'warning', title),
    info: (message: string, title?: string) => showToast(message, 'info', title),

    // Alertes modales
    modal: {
        success: (message: string, title = 'Succès!') => {
            return Swal.fire({
                ...defaultOptions,
                title: title,
                text: message,
                icon: 'success',
            });
        },

        error: (message: string, title = 'Erreur!') => {
            return Swal.fire({
                ...defaultOptions,
                title: title,
                text: message,
                icon: 'error',
            });
        },

        warning: (message: string, title = 'Attention!') => {
            return Swal.fire({
                ...defaultOptions,
                title: title,
                text: message,
                icon: 'warning',
            });
        },

        info: (message: string, title = 'Information') => {
            return Swal.fire({
                ...defaultOptions,
                title: title,
                text: message,
                icon: 'info',
            });
        },
    },

    // Confirmation
    confirm: (message: string, title = 'Confirmation') => {
        return Swal.fire({
            ...defaultOptions,
            title: title,
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Confirmer',
            cancelButtonText: 'Annuler',
        });
    },

    // Confirmation de suppression
    deleteConfirm: async (message = 'Cette action est définitive.', title = 'Confirmer la suppression') => {
        const result = await Swal.fire({
            ...defaultOptions,
            title: title,
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#9b2c22',
            cancelButtonColor: '#5b6658',
            confirmButtonText: 'Supprimer',
            cancelButtonText: 'Annuler',
        });

        return result.isConfirmed;
    },

    // Loading
    loading: (message = 'Traitement en cours...') => {
        Swal.fire({
            title: message,
            allowEscapeKey: false,
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            },
        });
    },

    // Fermer le loading
    close: () => {
        Swal.close();
    },
};

export default Alert;
