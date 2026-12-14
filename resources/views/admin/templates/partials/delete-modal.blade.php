<div class="fixed inset-0 bg-black/60 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
    <div class="bg-white rounded-3xl w-full max-w-sm overflow-hidden shadow-2xl p-6 text-center">
        <div class="size-14 rounded-full bg-error/10 text-error flex items-center justify-center mx-auto mb-4">
            <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
                <path d="M12 9v4" />
                <path d="M12 17h.01" />
            </svg>
        </div>
        <h3 class="font-bold text-xl text-foreground">Hapus Template?</h3>
        <p class="text-sm text-secondary mt-2 leading-relaxed">
            Template <strong class="text-foreground">{{ $deletingTemplate->name }}</strong> akan dihapus permanen. Tindakan ini ditolak bila sudah dipakai pada undangan user.
        </p>
        <div class="mt-6 flex flex-col gap-2.5">
            <button type="button" wire:click="deleteTemplate" class="w-full py-3 rounded-full bg-error text-white text-sm font-bold hover:opacity-90 cursor-pointer">
                Ya, Hapus Template
            </button>
            <button type="button" wire:click="closeDeleteModal" class="w-full py-3 rounded-full ring-1 ring-border text-sm font-medium text-foreground hover:bg-muted cursor-pointer">
                Batal
            </button>
        </div>
    </div>
</div>
