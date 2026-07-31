<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PengawasanExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected array $rows;
    protected string $type;
    protected string $startDate;
    protected string $endDate;

    public function __construct(array $rows, string $type, string $startDate, string $endDate)
    {
        $this->rows = $rows;
        $this->type = $type;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function collection(): Collection
    {
        return collect($this->rows);
    }

    public function headings(): array
    {
        return [
            'ID Transaksi',
            'Durasi Layanan',
            'Durasi (Jam)',
            'Operator',
            'Judul Konsultasi',
            'Tanggal Transaksi',
            'Jenis Konsumen',
            'Waktu Delegasi Terakhir',
            'Waktu Respon',
        ];
    }

    public function map($row): array
    {
        return [
            $row['id_transaksi'],
            $row['durasi_layanan'],
            $row['durasi_jam'],
            $row['operator'],
            $row['judul_konsultasi'],
            $row['tanggal_transaksi'],
            $row['jenis_konsumen'],
            $row['waktu_delegasi_terakhir'],
            $row['waktu_respon'],
        ];
    }
}
