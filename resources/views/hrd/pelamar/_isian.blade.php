{{-- Isian data pelamar — dipakai HRD & formulir publik. $row = Pelamar, $publik = kolom seleksi wajib diisi --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="nama" label="Nama Lengkap" :value="$row->nama" required />
    <x-field name="jenis_kelamin" label="Jenis Kelamin" :value="$row->jenis_kelamin" :options="\App\Models\Karyawan::JENIS_KELAMIN" required />
    <x-field name="tempat_lahir" label="Tempat Lahir" :value="$row->tempat_lahir" />
    <x-field name="tanggal_lahir" label="Tanggal Lahir" type="date" :value="$row->tanggal_lahir?->format('Y-m-d')" :required="$publik" />
    <x-field name="no_hp" label="Nomor HP / WhatsApp" :value="$row->no_hp" required />
    <x-field name="email" label="Email" type="email" :value="$row->email" :required="$publik" />
</div>
<x-field name="alamat" label="Alamat Tempat Tinggal" :value="$row->alamat" textarea :required="$publik" />
<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="jenjang" label="Pendidikan Terakhir" :value="$row->jenjang" :options="\App\Models\Hrd\Pendidikan::JENJANG" :required="$publik" />
    <x-field name="institusi" label="Nama Sekolah / Kampus" :value="$row->institusi" :required="$publik" />
    <x-field name="jurusan" label="Jurusan" :value="$row->jurusan" />
    <x-field name="tahun_lulus" label="Tahun Lulus" :value="$row->tahun_lulus" />
</div>
<x-field name="pengalaman" label="Pengalaman Kerja" :value="$row->pengalaman" textarea hint="Tempat kerja, posisi, dan tahunnya. Boleh kosong." />
