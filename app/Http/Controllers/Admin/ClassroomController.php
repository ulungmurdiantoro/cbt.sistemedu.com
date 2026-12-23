<?php

namespace App\Http\Controllers\Admin;

use App\Models\Classroom;
use App\Models\ParticipantResult;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Http\Controllers\Controller;

class ClassroomController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //get classrooms
        $classrooms = Classroom::when(request()->q, function($classrooms) {
            $classrooms = $classrooms->where('title', 'like', '%'. request()->q . '%');
        })->orderByRaw("CAST(SUBSTRING_INDEX(kode_skema, '-', -1) AS UNSIGNED)")->paginate(10);

        //append query string to pagination links
        $classrooms->appends(['q' => request()->q]);

        //render with inertia
        return inertia('Admin/Classrooms/Index', [
            'classrooms' => $classrooms,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //render with inertia
        return inertia('Admin/Classrooms/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $request->validate([
            'title'      => 'required|string|unique:classrooms',
            'title_en'   => 'nullable|string|max:255',
            'kode_skema' => 'nullable|string|max:100',
            'gelar'      => 'nullable|string|max:100',
        ]);

        Classroom::create([
            'classrooms_code' => 'clsr-' . Str::ulid(),
            'kode_skema'      => $request->kode_skema,
            'gelar'           => $request->gelar,
            'title'           => $request->title,
            'title_en'        => $request->title_en,
        ]);

        //redirect
        return redirect()->route('admin.classrooms.index');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($classrooms_code)
    {
        //get classroom
        $classroom = Classroom::where('classrooms_code', $classrooms_code)->firstOrFail();

        //render with inertia
        return inertia('Admin/Classrooms/Edit', [
            'classroom' => $classroom,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Classroom $classroom)
    {
        $request->validate([
            'title'      => 'required|string|unique:classrooms,title,'.$classroom->id,
            'title_en'   => 'nullable|string|max:255',
            'kode_skema' => 'nullable|string|max:100',
            'gelar'      => 'nullable|string|max:100',
        ]);

        $classroom->update([
            'kode_skema' => $request->kode_skema,
            'gelar'      => $request->gelar,
            'title'      => $request->title,
            'title_en'   => $request->title_en,
        ]);

        //redirect
        return redirect()->route('admin.classrooms.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //get classroom
        $classroom = Classroom::findOrFail($id);

        // Menghapus skema ikut menghapus peserta (cascade) beserta hasilnya.
        ParticipantResult::preventLosingNumbers(
            ParticipantResult::whereHas('student', fn ($q) => $q->where('classroom_id', $classroom->id)),
            'Peserta skema ini'
        );
        \App\Models\AsesorHonorPayment::preventLosingPayments(
            \App\Models\AsesorAssignment::whereHas('student', fn ($q) => $q->where('classroom_id', $classroom->id)),
            \App\Models\PkHonorItem::whereIn('student_id', \App\Models\Student::where('classroom_id', $classroom->id)->select('id')),
            'Peserta skema ini'
        );

        //delete classroom
        $classroom->delete();

        //redirect
        return redirect()->route('admin.classrooms.index');
    }
}