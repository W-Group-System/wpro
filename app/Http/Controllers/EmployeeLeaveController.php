<?php

namespace App\Http\Controllers;

use App\Attendance;
use App\AttendanceLog;
use App\AttendanceDetailedReport;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\EmployeeApproverController;
use App\Employee;
use App\ScheduleData;
use App\Leave;
use App\EmployeeLeave;
use Carbon\Carbon;
use App\EmployeeOb;
use App\EmployeeLeaveCredit;
use App\EmployeeLeaveList;
use App\SlBank;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RealRashid\SweetAlert\Facades\Alert;

use DateTime;

class EmployeeLeaveController extends Controller
{
    public function leaveBalances(Request $request)
    {

        $today = date('Y-m-d');
        $from = isset($request->from) ? $request->from : date('Y-m-d',(strtotime ( '-1 month' , strtotime ( $today) ) ));
        $to = isset($request->to) ? $request->to : date('Y-m-d',(strtotime ( '+1 month' , strtotime ( $today) ) ));
        $status = isset($request->status) ? $request->status : 'Pending';

        // PVL Validity until march only
        $isPVLvalidMonth = false;
        $endOfMarch = Carbon::now()->startOfYear()->addMonths(2)->endOfMonth();
        $today = Carbon::today();

        if ($today->lt($endOfMarch)) {
            $isPVLvalidMonth = true;
        }
        // PVL Validity until march only

        $employee_status = Employee::where('user_id',auth()->user()->id)->first();
        // dd($employee_status->ScheduleData);
        $used_vl = checkUsedSLVLSILLeave(auth()->user()->id,1,$employee_status->original_date_hired,$employee_status->ScheduleData);
        $used_sl = checkUsedSLVLSILLeave(auth()->user()->id,2,$employee_status->original_date_hired,$employee_status->ScheduleData);
        $used_sil = checkUsedSLVLSILLeave(auth()->user()->id,10,$employee_status->original_date_hired,$employee_status->ScheduleData);
        // dd($used_sl);
        $used_ml = checkUsedLeave(auth()->user()->id,3);
        $used_pl = checkUsedLeave(auth()->user()->id,4);
        $used_spl = checkUsedLeave(auth()->user()->id,5);
        $used_splw = checkUsedLeave(auth()->user()->id,7);
        $used_splvv = checkUsedLeave(auth()->user()->id,9);
        $used_el = checkUsedLeave(auth()->user()->id,6);
        $used_bl = checkUsedLeave(auth()->user()->id,11);
        $used_mc = checkUsedLeave(auth()->user()->id,12);
        $used_pvl =  checkUsedPvl(auth()->user()->id,1,14,$employee_status->ScheduleData);
        $used_psl =  checkUsedPsl(auth()->user()->id,2,15,$employee_status->ScheduleData);

        $earned_vl = checkEarnedLeave(auth()->user()->id,1,$employee_status->original_date_hired);
        $earned_sl = checkEarnedLeave(auth()->user()->id,2,$employee_status->original_date_hired);
        $earned_sil = checkEarnedLeave(auth()->user()->id,10,$employee_status->original_date_hired);

        
        $leave_types = Leave::all(); //masterfile
        $employee_leaves = EmployeeLeave::with('user','leave','schedule', 'dailySchedules')
                                            ->where('user_id',auth()->user()->id)
                                            ->where('status',$status)
                                            // ->where(function($q)use($from, $to) {
                                            //     $q->where('date_from', $from)
                                            //         ->where('date_to', $to);
                                            // })
                                            ->whereBetween('date_from', [$from, $to])
                                            ->orderBy('created_at','DESC')
                                            ->get();
        // dd($employee_leaves);
        $employee_leaves_all = EmployeeLeave::with('user','leave','schedule', 'dailySchedules')
                                            ->where('user_id',auth()->user()->id)
                                            ->get();

        $get_leave_balances = new LeaveBalanceController;
        $get_approvers = new EmployeeApproverController;
        $leave_balances = EmployeeLeaveCredit::with('leave')->where('user_id',auth()->user()->id)->get();
        $all_approvers = $get_approvers->get_approvers(auth()->user()->id);
        
        $allowed_to_file = true;
        //Validate Project Based
        if($employee_status->classification == '3' || $employee_status->classification == '5'){
            $date_from = new DateTime($employee_status->original_date_hired);
            $date_diff = $date_from->diff(new DateTime(date('Y-m-d')));
            $total_months = (($date_diff->y) * 12) + ($date_diff->m);

            if($total_months > 5){
                $allowed_to_file = true;
            }else{
                $allowed_to_file = false;
            }
        }

        // $attendance_logs = Attendance::where('employee_code', auth()->user()->employee->employee_number)->orderBy('id', 'desc')->get()->take(2);
        $last_logs = date('Y-m-d');
        // $threeDaysAgo = date('Y-m-d', strtotime('-3 weekdays'));
        $employeeCode = auth()->user()->employee->employee_number;
        $scheduleId = $employee_status->schedule_id;
        $schedules = $employee_status->ScheduleData;

        $date = Carbon::today();
        $workingDays = 0;
        while ($workingDays < 3) {

            $date->subDay();

            $checkDate = $date->format('Y-m-d');

            // Skip holidays
            if (checkIfHoliday($checkDate, $employee_status->location)) {
                continue;
            }

            // Get employee's schedule for this date
            $schedule = employeeSchedule(
                $schedules,
                $checkDate,
                $scheduleId,
                $employeeCode
            );

            // Skip rest days or dates without a working schedule
            if (!$schedule || empty($schedule->time_in_from)) {
                continue;
            }

            $workingDays++;
        }

        $threeDaysAgo = $date->format('Y-m-d');

        // dd($threeDaysAgo);
        $attendance_logs = AttendanceLog::where('emp_code', auth()->user()->employee->employee_number)
            // ->orderBy('date', 'desc')
            ->orderBy('datetime', 'desc')
            ->whereDate('date', '<', $threeDaysAgo)
            ->first();
        $attendance_obs = EmployeeOb::whereHas('employee', function($query) {
                $query->where('user_id', auth()->user()->employee->user_id);
            })
            ->where('status', 'Approved')
            ->orderBy('applied_date', 'desc')
            ->whereDate('applied_date', '<', $threeDaysAgo)
            ->first();
        // dd($attendance_logs);
        if($attendance_logs)
        {
            $last_logs = date('Y-m-d', strtotime($attendance_logs->date ));
        }
        if($attendance_obs)
        {
           if($attendance_obs->applied_date >= $last_logs)
           {
            $last_logs = date('Y-m-d',strtotime($attendance_obs->applied_date));
           }
        }
        // $last_logs = date('Y-m-d',strtotime($last_logs. "+1  day"));
        $last_logs = date('Y-m-d',strtotime($last_logs));
        if($last_logs >= date('Y-m-d', strtotime('-3 weekdays')))
        {
            $last_logs = date('Y-m-d', strtotime('-3 weekdays'));
        }
        // if ($attendance_logs)
        // {
        //     $last_time = date('H:i:s', strtotime($attendance_logs->datetime));
        //     if ($last_time <= '16:00:00')
        //     {
        //         $last_logs = date('Y-m-d', strtotime('-3 weekdays'));
        //     }
        // }
        // dd($last_logs);
        $attendance_report = AttendanceDetailedReport::where('employee_no', auth()->user()->employee->employee_code)
            ->pluck('log_date')
            ->toArray();

        $cut_off_date = AttendanceDetailedReport::where('employee_no', auth()->user()->employee->employee_code)
            ->orderBy('id', 'desc')
            ->first();

        $sl_bank = SlBank::where('employee_id', auth()->user()->employee->id)->first();

        $used_sl_this_yr = usedSlVlThisYear(auth()->user()->id,2,$employee_status->original_date_hired,$employee_status->ScheduleData);
        $used_vl_this_yr = usedSlVlThisYear(auth()->user()->id,1,$employee_status->original_date_hired,$employee_status->ScheduleData);
        $count_previous_vl_used = countPreviousVLUsed(auth()->user()->id,1,$employee_status->original_date_hired,$employee_status->ScheduleData);
        
        $employee_leave_lists = EmployeeLeaveList::where('user_id', auth()->user()->id)->get();

        return view('forms.leaves.leaves',
        array(
            'header' => 'forms',
            'leave_balances' => $leave_balances,
            'all_approvers' => $all_approvers,
            'employee_leaves' => $employee_leaves,
            'employee_leaves_all' => $employee_leaves_all,
            'leave_types' => $leave_types,
            'employee_status' => $employee_status,
            'used_vl' => $used_vl,
            'used_sl' => $used_sl,
            'used_sil' => $used_sil,
            'used_ml' => $used_ml,
            'used_pl' => $used_pl,
            'used_spl' => $used_spl,
            'used_splw' => $used_splw,
            'used_splvv' => $used_splvv,
            'used_el' => $used_el,
            'used_bl' => $used_bl,
            'earned_vl' => $earned_vl,
            'earned_sl' => $earned_sl,
            'earned_sil' => $earned_sil,
            'allowed_to_file' => $allowed_to_file,
            'from' => $from,
            'to' => $to,
            'status' => $status,
            'attendance_logs' => $attendance_logs,
            'attendance_report' => $attendance_report,
            'last_logs' => $last_logs,
            'cut_off' => $cut_off_date,
            'sl_bank' => $sl_bank,
            'used_sl_this_yr' => $used_sl_this_yr,
            'used_vl_this_yr' => $used_vl_this_yr,
            'count_previous_vl_used' => $count_previous_vl_used,
            'employee_leave_lists' => $employee_leave_lists,
            'used_mc' => $used_mc,
            'used_pvl' => $used_pvl,
            'used_psl' => $used_psl,
            'isPVLvalidMonth' => $isPVLvalidMonth
        ));
    }  

    private function normalizeDailyLeaveDates(Request $request)
    {
        if ($request->date_from && $request->leave_type != 3) {
            $request->merge([
                'date_to' => $request->date_from,
            ]);
        }
    }

    private function getLeaveDateBlockReason(Employee $employee, $leaveDate)
    {
        $leaveDate = date('Y-m-d', strtotime($leaveDate));

        $holidayType = checkIfHoliday($leaveDate, $employee->location);
        if (
            $holidayType &&
            ($employee->work_description != 'Non-Monthly' || $holidayType != 'Special Holiday')
        ) {
            return 'Selected leave date is a holiday.';
        }

        $schedule = employeeScheduleV2(
            $employee->ScheduleData,
            $employee->daily_schedules,
            $leaveDate,
            $employee->schedule_id,
            $employee->employee_code
        );

        $isRestDay = $schedule ? isRestDayBySchedule($schedule) : isRestDay($leaveDate);

        if ($isRestDay == 1) {
            return 'Selected leave date is a rest day.';
        }

        return null;
    }

    private function getDailyLeaveCount(Employee $employee, Request $request)
    {
        return get_count_days(
            $employee->daily_schedules,
            $employee->ScheduleData,
            $request->date_from,
            $request->date_to,
            0,
            1
        );
    }


    public function new(Request $request)
    {
        $employee = Employee::with('daily_schedules', 'ScheduleData')->where('user_id',Auth::user()->id)->first();
        $this->normalizeDailyLeaveDates($request);

        if (!$request->date_from)
        {
            Alert::warning('Please select a leave date.')->persistent('Dismiss');
            return back();
        }

        if ($request->leave_type == 3 && !$request->date_to)
        {
            Alert::warning('Please select a maternity leave end date.')->persistent('Dismiss');
            return back();
        }

        if ($request->leave_type != 3 && $request->date_from != $request->date_to)
        {
            Alert::warning('Leave filing should be daily only. Please select one leave date.')->persistent('Dismiss');
            return back();
        }

        if ($request->date_from > $request->date_to)
        {
            Alert::warning('Date From is cannot be greater than Date To')->persistent('Dismiss');
            return back();
        }

        // $blockReason = $this->getLeaveDateBlockReason($employee, $request->date_from);
        // if ($blockReason)
        // {
        //     Alert::error($blockReason)->persistent('Dismiss');
        //     return back();
        // }
        if ($request->leave_type != 3) {
            $blockReason = $this->getLeaveDateBlockReason($employee, $request->date_from);

            if ($blockReason)
            {
                Alert::error($blockReason)->persistent('Dismiss');
                return back();
            }
        }

        $count_days = $this->getDailyLeaveCount($employee, $request);
        if($request->withpay == 'on'){
            $existing_date_leave = EmployeeLeave::where(function($q)use($request) {
                    $q->where('date_from', '<=', $request->date_to)
                        ->where('date_to', '>=', $request->date_from);
                })
                ->where('leave_type', $request->leave_type)
                ->where('user_id', auth()->user()->id)
                ->whereIn('status', ['Pending', 'Approved'])
                ->first();
            
            if ($existing_date_leave != null)
            {
                Alert::error('Error. You have a file leave on that day')->persistent('Dismiss');
                return back();
            }

            if($count_days == 1){
                if($request->halfday == '1'){
                    $count_days = 0.5;
                }
            }
            if($request->leave_balances >= $count_days){
                $new_leave = new EmployeeLeave;
                $new_leave->user_id = Auth::user()->id;
                $emp = Employee::where('user_id',auth()->user()->id)->first();
                $new_leave->schedule_id = $emp->schedule_id;
                $new_leave->leave_type = $request->leave_type;
                $new_leave->date_from = $request->date_from;
                $new_leave->date_to = $request->date_to;
                $new_leave->reason = $request->reason;
                $new_leave->withpay = $request->withpay == 'on' ? 1 : 0 ;
                $new_leave->halfday = (isset($request->halfday)) ? $request->halfday : 0 ; 
                $new_leave->halfday_status = $request->halfday == '1' && (isset($request->halfday_status)) ? $request->halfday_status : "" ; 
                if ($request->leave_type == 14 || $request->leave_type == 15)
                {
                    $new_leave->is_previous_year = 1;
                    
                    // PVL Validity until march only
                    if ($request->leave_type == 14) {
                        $startDate = Carbon::parse($request->date_from);
                        $endOfMarch = Carbon::now()->startOfYear()->addMonths(2)->endOfMonth();
                        $endDate = Carbon::parse($request->date_to);

                        if ($startDate->gt($endOfMarch) || $endDate->gt($endOfMarch)) {
                            Alert::warning('Your requested dates to use previous vacation leave must be between January to March only.')->persistent('Dismiss');
                            return back();
                        }
                    }
                    // PVL Validity until march only
                }

                if($request->file('attachment')){
                    $logo = $request->file('attachment');
                    $original_name = $logo->getClientOriginalName();
                    $name = time() . '_' . $logo->getClientOriginalName();
                    $logo->move(public_path() . '/images/', $name);
                    $file_name = '/images/' . $name;
                    $new_leave->attachment = $file_name;
                }

                $new_leave->status = 'Pending';
                $new_leave->level = 0;
                $new_leave->created_by = Auth::user()->id;
                $new_leave->save();

                Alert::success('Successfully Stored')->persistent('Dismiss');
                return back();
            }else{
                Alert::warning('Insufficient Balance. Please try again.')->persistent('Dismiss');
                return back();
            }
        }else{
            $existing_date_leave = EmployeeLeave::where(function($q)use($request) {
                    $q->where('date_from', '<=', $request->date_to)
                        ->where('date_to', '>=', $request->date_from);
                })
                ->where('user_id', auth()->user()->id)
                ->whereIn('status', ['Pending', 'Approved'])
                ->first();
            
            // if ($existing_date_leave != null)
            // {
            //     Alert::error('Error. You have a file leave on that day')->persistent('Dismiss');
            //     return back();
            // }
            if ($request->leave_type == 13 || $request->leave_type == 3)
            {
                $new_leave = new EmployeeLeave;
                $new_leave->user_id = Auth::user()->id;
                $emp = Employee::where('user_id',auth()->user()->id)->first();
                $new_leave->schedule_id = $emp->schedule_id;
                $new_leave->leave_type = $request->leave_type;
                $new_leave->date_from = $request->date_from;
                $new_leave->date_to = $request->date_to;
                $new_leave->reason = $request->reason;
                $new_leave->withpay = $request->withpay == 'on' ? 1 : 0 ;
                $new_leave->halfday = (isset($request->halfday)) ? $request->halfday : 0 ; 
                $new_leave->halfday_status = $request->halfday == '1' && (isset($request->halfday_status)) ? $request->halfday_status : "" ; 
    
                if($request->file('attachment')){
                    $logo = $request->file('attachment');
                    $original_name = $logo->getClientOriginalName();
                    $name = time() . '_' . $logo->getClientOriginalName();
                    $logo->move(public_path() . '/images/', $name);
                    $file_name = '/images/' . $name;
                    $new_leave->attachment = $file_name;
                }
    
                $new_leave->status = 'Pending';
                $new_leave->level = 0;
                $new_leave->created_by = Auth::user()->id;
                $new_leave->save();
    
                Alert::success('Successfully Stored')->persistent('Dismiss');
                return back();
            }
            else
            {
                Alert::warning('Insufficient Balance. Please try again.')->persistent('Dismiss');
                return back();
            }
        }
        
    }

    public function edit_leave(Request $request, $id)
    {
        // dd($request->all());
        $employee = Employee::with('daily_schedules', 'ScheduleData')->where('user_id',Auth::user()->id)->first();
        $this->normalizeDailyLeaveDates($request);

        if (!$request->date_from)
        {
            Alert::warning('Please select a leave date.')->persistent('Dismiss');
            return back();
        }

        $blockReason = $this->getLeaveDateBlockReason($employee, $request->date_from);
        if ($blockReason)
        {
            Alert::error($blockReason)->persistent('Dismiss');
            return back();
        }

        $count_days = $this->getDailyLeaveCount($employee, $request);
        if($request->withpay == 'on'){

            if($count_days == 1){
                if($request->halfday == '1'){
                    $count_days = 0.5;
                }
            }

            if($request->leave_balances >= $count_days){
                $new_leave = EmployeeLeave::findOrFail($id);
                $new_leave->user_id = Auth::user()->id;
                $new_leave->leave_type = $request->leave_type;
                $new_leave->date_from = $request->date_from;
                $new_leave->date_to = $request->date_to;
                $new_leave->reason = $request->reason;
                $new_leave->withpay = $request->leave_type == 13 ? 0 : 1;
                $new_leave->halfday = (isset($request->halfday)) ? $request->halfday : 0 ; 
                $new_leave->halfday_status = $request->halfday == '1' && (isset($request->halfday_status)) ? $request->halfday_status : ""; 

                $logo = $request->file('attachment');
                if(isset($logo)){
                    $original_name = $logo->getClientOriginalName();
                    $name = time() . '_' . $logo->getClientOriginalName();
                    $logo->move(public_path() . '/images/', $name);
                    $file_name = '/images/' . $name;
                    $new_leave->attachment = $file_name;
                }
                $new_leave->status = 'Pending';
                $new_leave->level = 0;
                $new_leave->created_by = Auth::user()->id;
                $new_leave->save();

                Alert::success('Successfully Updated')->persistent('Dismiss');
                return back();
            }else{

                Alert::warning('Insufficient Balance. Please try again.')->persistent('Dismiss');
                return back();
            }
        }else{
            $new_leave = EmployeeLeave::findOrFail($id);
            $new_leave->user_id = Auth::user()->id;
            $new_leave->leave_type = $request->leave_type;
            $new_leave->date_from = $request->date_from;
            $new_leave->date_to = $request->date_to;
            $new_leave->reason = $request->reason;
            $new_leave->withpay = $request->leave_type == 13 ? 0 : 1;
            $new_leave->halfday = (isset($request->halfday)) ? $request->halfday : 0 ; 
            $new_leave->halfday_status = $request->halfday == '1' && (isset($request->halfday_status)) ? $request->halfday_status : ""; 

            $logo = $request->file('attachment');
            if(isset($logo)){
                $original_name = $logo->getClientOriginalName();
                $name = time() . '_' . $logo->getClientOriginalName();
                $logo->move(public_path() . '/images/', $name);
                $file_name = '/images/' . $name;
                $new_leave->attachment = $file_name;
            }
            $new_leave->status = 'Pending';
            $new_leave->level = 0;
            $new_leave->created_by = Auth::user()->id;
            $new_leave->save();

            Alert::success('Successfully Updated')->persistent('Dismiss');
            return back();

            // if($request->leave_balances >= $count_days){
            // }
            // else
            // {
            //     Alert::warning('Insufficient Balance. Please try again.')->persistent('Dismiss');
            //     return back();
            // }
        }
    }

    public function hr_edit_leave(Request $request, $id)
    {
        // dd($request->all());
        $employee = Employee::where('user_id',Auth::user()->id)->first();
        $new_leave = EmployeeLeave::findOrFail($id);
        $new_leave->leave_type = $request->leave_type;
        $new_leave->date_from = $request->date_from;
        $new_leave->date_to = $request->date_to;
        $new_leave->withpay = $request->withpay == 'on' ? 1 : 0 ;
        $new_leave->halfday = isset($request->halfday) ? 1 : 0;
        $new_leave->halfday_status = $new_leave->halfday ? ($request->halfday_status ?? "") : ""; 
        $new_leave->save();

            Alert::success('Successfully Updated')->persistent('Dismiss');
            return back();
        }

    public function disable_leave($id)
    {
        EmployeeLeave::Where('id', $id)->update(['status' => 'Cancelled']);
        Alert::success('Leave has been cancelled.')->persistent('Dismiss');
        return back();
        
    }
    public function request_to_cancel(Request $request,$id)
    {
        EmployeeLeave::Where('id', $id)->update([
                        'request_to_cancel' => '1',
                        'request_to_cancel_remarks' => $request->request_to_cancel_remarks,
                    ]);
        Alert::success('Leave Request to Cancel has been saved.')->persistent('Dismiss');
        return back();
        
    }
    public function void_request_to_cancel($id)
    {
        EmployeeLeave::Where('id', $id)->update([
                        'request_to_cancel' => null,
                        'request_to_cancel_remarks' => null,
                    ]);
        Alert::success('Request to Cancel Leave has been Void.')->persistent('Dismiss');
        return back();
        
    }
    public function approve_request_to_cancel(Request $request,$id)
    {
        EmployeeLeave::Where('id', $id)->update([
                            'status' => 'Declined',
                            'approval_remarks' => 'Request to Cancel',
                            'request_to_cancel' => '2',
                        ]);

        Alert::success('Request to Cancel Leave has been Approved.')->persistent('Dismiss');
        return back();
        
    }
    public function decline_request_to_cancel(Request $request,$id)
    {
        EmployeeLeave::Where('id', $id)->update([
                            'request_to_cancel' => 0
                        ]);

        Alert::success('Request to Cancel Leave has been Declined.')->persistent('Dismiss');
        return back();
        
    }        

    public function upload_attachment(Request $request, $id)
    {
        $request->validate([
            'leave_file' => 'required|mimes:jpg,jpeg,png,pdf,doc,docx|max:2048'
        ]);

        $file = $request->file('leave_file');
        //Remove special characters and spaces from the original file name
        $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();
        $safeName = Str::slug($baseName) ?: 'attachment';
        $fileName = time().'_'.$safeName.'.'.$extension;
        // $filePath = $file->storeAs('leaves', $fileName, 'public');
        $file->move(public_path('storage/leaves'),$fileName);

        $attachment = EmployeeLeave::findOrFail($id);
        $attachment->leave_file = '/leaves/'.$fileName;
        $attachment->save();

        return response()->json(['success' => 'File uploaded successfully']);
    }
}
