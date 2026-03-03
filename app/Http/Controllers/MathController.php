<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\MathService;
use App\Models\CalculationHistory;

class MathController extends Controller
{
    protected $mathService;

    public function __construct(MathService $mathService)
    {
        $this->mathService = $mathService;
    }

    /*
    |--------------------------------------------------------------------------
    | ALUR IDENTITAS USER
    |--------------------------------------------------------------------------
    */

    public function showUserForm()
    {
        if (session()->has('user_name')) {
            return redirect()->route('math.zscore');
        }
        return view('math.user');
    }

    public function setUser(Request $request)
    {
        $request->validate(['user_name' => 'required|min:2|max:50']);
        session(['user_name' => $request->user_name]);
        return redirect()->route('math.index');
    }

    /*
    |--------------------------------------------------------------------------
    | HALAMAN UTAMA & KALKULATOR
    |--------------------------------------------------------------------------
    */

    public function index()
    {
        if (!session()->has('user_name')) {
            return redirect()->route('math.user');
        }
        $histories = CalculationHistory::latest()->take(4)->get();
        return view('math.zscore', compact('histories'));
    }

    public function arithmetic(Request $request)
    {
        $request->validate([
            'num1' => 'required|numeric',
            'num2' => 'required|numeric',
            'operation' => 'required'
        ]);

        $result = $this->mathService->calculate($request->num1, $request->num2, $request->operation);
        
        $symbols = ['add' => '+', 'subtract' => '-', 'multiply' => '×', 'divide' => '÷', 'power' => '^', 'sqrt' => '√'];
        $operationSymbol = $symbols[$request->operation] ?? $request->operation;
        $formula = ($request->operation == 'sqrt') ? "√ {$request->num1}" : "{$request->num1} {$operationSymbol} {$request->num2}";

        CalculationHistory::create([
            'user_name' => session('user_name', 'Guest'),
            'formula'   => $formula,
            'result'    => $result,
            'type'      => 'Aritmatika'
        ]);

        $explanation = $this->mathService->getExplanation($request->num1, $request->num2, $request->operation, $result);
        $status = ($result > 112665) ? "Sehat" : "Normal/Perlu Cek";
        $histories = CalculationHistory::latest()->take(5)->get();

        return view('math.arithmetic_detail', compact('result', 'status', 'explanation', 'histories'));
    }

    /*
    |--------------------------------------------------------------------------
    | FITUR Z-SCORE (ALTMAN)
    |--------------------------------------------------------------------------
    */

    /*
|--------------------------------------------------------------------------
| TAMPILKAN FORM Z-SCORE
|--------------------------------------------------------------------------
*/
public function showZScore()
{
    // Mengarahkan ke file resources/views/math/zscore.blade.php
    return view('math.zscore');
}

/*
|--------------------------------------------------------------------------
| PROSES HITUNG Z-SCORE
|--------------------------------------------------------------------------
*/
public function calculateZScore(Request $request)
{
    // Validasi input dari form
    $request->validate([
        'a' => 'required|numeric',
        'b' => 'required|numeric',
        'c' => 'required|numeric',
        'd' => 'required|numeric',
        'e' => 'required|numeric',
    ]);

    // Rumus Altman Z-Score: 0.717A + 0.847B + 3.107C + 0.420D + 0.998E
    $z = (0.717 * $request->a) + 
         (0.847 * $request->b) + 
         (3.107 * $request->c) + 
         (0.420 * $request->d) + 
         (0.998 * $request->e);

    // Klasifikasi Hasil
    if ($z > 2.90) {
        $status = "Safe Zone (Zona Aman/Sehat)";
    } elseif ($z >= 1.23) {
        $status = "Grey Zone (Zona Abu-Abu/Rawan)";
    } else {
        $status = "Distress Zone (Zona Merah/Bangkrut)";
    }

    // Simpan ke History (Opsional)
    \App\Models\CalculationHistory::create([
        'user_name' => session('user_name', 'Guest'),
        'formula'   => 'Altman Z-Score',
        'result'    => number_format($z, 3),
        'type'      => 'Z-Score'
    ]);

    // Kirimkan data input (a, b, c, d, e) kembali ke view
    return view('math.zscore_result', [
    'z' => $z,
    'status' => $status,
    'details' => [
        'A' => ['val' => $request->a, 'coef' => 0.717, 'res' => $request->a * 0.717],
        'B' => ['val' => $request->b, 'coef' => 0.847, 'res' => $request->b * 0.847],
        'C' => ['val' => $request->c, 'coef' => 3.107, 'res' => $request->c * 3.107],
        'D' => ['val' => $request->d, 'coef' => 0.420, 'res' => $request->d * 0.420],
        'E' => ['val' => $request->e, 'coef' => 0.998, 'res' => $request->e * 0.998],
    ]
    ]);
    }


    /*
    |--------------------------------------------------------------------------
    | ADMIN & REPORTING
    |--------------------------------------------------------------------------
    */

    public function report()
    {
        $chartData = $this->getMonthlyChartData();
        $histories = CalculationHistory::latest()->get();
        return view('math.report', compact('histories', 'chartData'));
    }

    public function dashboard()
    {
        return view('admin.dashboard', [
            'totalCalculations' => CalculationHistory::count(),
            'activeUsers' => CalculationHistory::distinct('user_name')->count(),
            'recentHistories' => CalculationHistory::latest()->take(5)->get(),
            'chartData' => $this->getMonthlyChartData()
        ]);
    }

    private function getMonthlyChartData()
    {
        $monthlyData = array_fill(1, 12, 0);
        // Sesuaikan strftime jika pake SQLite, atau MONTH() jika MySQL
        $counts = CalculationHistory::selectRaw("MONTH(created_at) as month, count(*) as total")
            ->whereRaw("YEAR(created_at) = ?", [date('Y')])
            ->groupBy('month')
            ->pluck('total', 'month');

        foreach ($counts as $month => $total) {
            $monthlyData[(int)$month] = $total;
        }
        return array_values($monthlyData);
    }

    public function clearHistory($type)
    {
        CalculationHistory::where('type', $type)->delete();
        return back()->with('success', 'History berhasil dihapus!');
    }

    public function destroyHistory($id)
    {
        CalculationHistory::findOrFail($id)->delete();
        return back()->with('success', 'Data berhasil dihapus.');
    }

    
}