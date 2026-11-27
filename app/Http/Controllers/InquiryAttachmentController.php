<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class InquiryAttachmentController extends Controller
{
    /**
     * Lampiran permintaan belum tersedia (tidak ada model/migrasi penyimpanan).
     * Kembalikan 404 yang stabil instead of 500 saat route model binding gagal.
     */
    public function show(Request $request)
    {
        abort(404);
    }
}
