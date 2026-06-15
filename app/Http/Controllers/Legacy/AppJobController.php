<?php

namespace App\Http\Controllers;

use App\Http\Traits\AppVersion;
use App\Jobs\ProcessS3FieldImage;
use App\Models\Answer;
use App\Models\Antenna;
use App\Models\Customer;
use App\Models\Decision;
use App\Models\Field;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Job;
use App\Models\Legacy\FixedWirelessAccess;
use App\Models\Legacy\Site;
use App\Models\Media;
use App\Models\Microwave;
use App\Models\Notification;
use App\Models\Port;
use App\Models\Position;
use App\Models\Radio;
use App\Models\Report;
use App\Models\Task;
use App\Models\Vehicle;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use stdClass;

class AppJobController extends Controller
{
    use AppVersion;

    public function mediaView(int $media_id)
    {
        if (! Auth::user()->can('company work read') && ! Auth::user()->can('client client-job read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $media = Media::where('id', $media_id)->where('company_id', config('company.id'))->first();
        if (! $media) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No media_id='.$media_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No media_id='.$media_id], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)])->getContent();
        } else {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)]);
        }
    }

    public function mediaAddFieldS3(Request $request, int $field_id)
    {
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'filename' => ['required'],
            'path' => ['required'],
            'markup' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $filename = $request->input('filename');
        $path = $request->input('path');

        if (request()->has('markup')) {
            try {
                $markup = json_decode(request()->input('markup'));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                }
            }
        } else {
            $markup = [];
        }

        // Create a pending media stub immediately (image may not be in S3 yet); job will process when it appears
        $media = new Media;
        $media->company_id = config('company.id');
        $media->user_id = Auth::id() ?: 0;
        $media->media_type = Media::MEDIATYPE_IMAGE;
        $media->media_use = Media::MEDIAUSE_FIELD;
        $media->media_use_id = $field_id;
        $media->name = $filename;
        $media->path = $path;
        $media->url = null;
        $media->s3status = Media::S3STATUS_PENDING;
        $media->markup = $markup;
        $media->size = 0;
        $media->save();

        ProcessS3FieldImage::dispatch($media);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)])->getContent();
        } else {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)]);
        }
    }

    public function mediaAddField(Request $request, int $field_id)
    {
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'file' => ['required', 'mimes:jpeg,png,jpg,gif,webp', 'max:30000'],
            'markup' => ['json'],
        ]);

        if ($validator->fails()) {
            return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
        }

        if (! isset($_FILES) || empty($_FILES)) {
            return response()->json(['pass' => false, 'error' => 'No file given'], 422);
        }

        if (request()->has('markup')) {
            try {
                $markup = json_decode(request()->input('markup'));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                }
            }
        } else {
            $markup = [];
        }

        $file = $request->file('file');
        if (! $file) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No file given'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No file given'], 422);
            }
        }

        $media = new Media;
        $media->put_field_image($field_id, $file);

        if (request()->has('markup')) {
            try {
                $media->markup = $markup;
                $media->save();
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
                }
            }
        }

        $media->dispatchScaleIfNeeded();
        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)])->getContent();
        } else {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)]);
        }
    }

    public function mediaUpdate(Request $request, int $media_id)
    {
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'file' => ['mimes:jpeg,png,jpg,gif,webp,pdf,xls,xlsx,xlsm,doc,docx', 'max:30000'],
            'markup' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $media = Media::where('id', $media_id)->where('company_id', config('company.id'))->first();
        if (! $media) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid media_id='.$media_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid media_id='.$media_id], 422);
            }
        }

        if (request()->has('markup')) {
            try {
                $markup = json_decode(request()->input('markup'));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                }
            }
        } else {
            $markup = [];
        }

        $file = $request->file('file');
        if ($file) {
            switch ($media->media_use) {
                case Media::MEDIAUSE_FIELD:
                    $media->put_field_image($media->media_use_id, $file);
                    break;
                case Media::MEDIAUSE_ANSWER:
                    $media->put_answer_image($media->media_use_id, $file);
                    break;

                default:
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                    }
            }
            $media->dispatchScaleIfNeeded();
        }

        if (request()->has('markup')) {
            try {
                $media->markup = $markup;
                $media->resetScaled();
                $media->save();
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
                }
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)])->getContent();
        } else {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)]);
        }
    }

    public function mediaUpdateS3(Request $request, int $media_id)
    {
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'filename' => ['required'],
            'path' => ['required'],
            'markup' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $filename = $request->input('filename');
        $path = $request->input('path');

        $media = Media::where('id', $media_id)->where('company_id', config('company.id'))->first();
        if (! $media) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid media_id='.$media_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid media_id='.$media_id], 422);
            }
        }

        if (request()->has('markup')) {
            try {
                $markup = json_decode(request()->input('markup'));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                }
            }
        } else {
            $markup = [];
        }

        switch ($media->media_use) {
            case Media::MEDIAUSE_FIELD:
                if (! $media->put_field_image_from_s3($media->media_use_id, $filename, $path)) {
                    // File may not be in S3 yet; mark pending and let job process when it appears
                    $media->name = $filename;
                    $media->path = $path;
                    $media->url = null;
                    $media->s3status = Media::S3STATUS_PENDING;
                    $media->save();
                    ProcessS3FieldImage::dispatch($media);
                } else {
                    $media->dispatchScaleIfNeeded();
                }
                break;
            case Media::MEDIAUSE_ANSWER:
                if (! $media->put_answer_image_from_s3($media->media_use_id, $filename, $path)) {
                    $media->name = $filename;
                    $media->path = $path;
                    $media->url = null;
                    $media->s3status = Media::S3STATUS_PENDING;
                    $media->save();
                    ProcessS3FieldImage::dispatch($media);
                } else {
                    $media->dispatchScaleIfNeeded();
                }
                break;

            default:
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid markup'], 422);
                }
        }

        if (request()->has('markup')) {
            try {
                $media->markup = $markup;
                $media->resetScaled();
                $media->save();
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
                }
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)])->getContent();
        } else {
            return response()->json(['pass' => true, 'media' => $this->mediaInfo($media)]);
        }
    }

    public function mediaDelete(int $media_id)
    {
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $media = Media::where('id', $media_id)->where('company_id', config('company.id'))->first();
        if (! $media) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No media_id='.$media_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No media_id='.$media_id], 422);
            }
        }

        try {
            // Trying to figure out why medias are deleted in valid answers.
            Log::error('Company:'.config('company.id').' AppController::mediaDelete - Deleting media_id='.$media_id);
            $media->delete();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function jobToDo()
    {
        Log::info('AppJobController::jobToDo');
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $jobs = Job::where('company_id', config('company.id'))->whereHas('users', function ($query) {
            $query->where('users.id', '=', Auth::id());
        })->get();

        $jobInfo = [];

        foreach ($jobs as $idx => $job) {

            $jobInfo[] = $job->apiJobInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'jobs' => $jobInfo])->getContent();
        } else {
            return response()->json(['pass' => true, 'jobs' => $jobInfo]);
        }
    }

    public function jobList()
    {
        Log::info('AppJobController::jobList');
        if (! Auth::user()->can('company job read') && ! Auth::user()->can('client client-job read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if (request()->has('start') && (intval(request()->input('start') > 0))) {
            $start = intval(request()->input('start'));
        } else {
            $start = 0;
        }

        if (request()->has('limit') && (intval(request()->input('limit') > 0))) {
            $limit = intval(request()->input('limit'));
        } else {
            $limit = 100;
        }

        if (request()->has('sort') && ! empty(trim(request()->input('sort')))) {
            $sort = trim(request()->input('sort'));
            $sorting = explode(':', $sort);
            if (isset($sorting[0])) {
                $sortColumn = $sorting[0];
            } else {
                $sortColumn = 'id';
            }
            if (isset($sorting[1])) {
                $sortDirection = $sorting[1];
            } else {
                $sortDirection = 'id';
            }

            if (! in_array($sortColumn, ['id', 'task_id', 'assigned', 'customer_id', 'status', 'site_id'])) {
                $sortColumn = 'assigned';
            }
            if (! in_array($sortDirection, ['asc', 'Asc', 'ASC', 'desc', 'Desc', 'DESC'])) {
                $sortDirection = 'DESC';
            }
        } else {
            $sortColumn = 'id';
            $sortDirection = 'DESC';
        }

        $query = Job::join('sites', 'jobs.site_id', '=', 'sites.id')->where('jobs.company_id', config('company.id'));

        if (request()->has('search') && ! empty(trim(request()->input('search')))) {
            $term = trim(request()->input('search'));
            $query->whereExists(function ($subQuery) use ($term) {
                $subQuery->select(DB::raw(1))
                    ->from('job_task')
                    ->join('tasks', 'job_task.task_id', '=', 'tasks.id')
                    ->whereColumn('job_task.job_id', 'jobs.id')
                    ->where('tasks.name', 'like', '%'.$term.'%');
            });
            $query->orWhereIn('site_id', DB::table('sites')->where('identifier', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->pluck('id')->toArray());
        }

        if (request()->has('filter') && ! empty(trim(request()->input('filter')))) {
            $filters = explode(',', request()->input('filter'));
            foreach ($filters as $filter) {
                $filtering = explode(':', $filter);
                if (isset($filtering[0]) & isset($filtering[1])) {
                    $filterColumn = $filtering[0];
                    $filterValue = $filtering[1];
                    if (in_array($filterColumn, ['task_id', 'assigned', 'customer_id', 'status', 'site_name', 'site_identifier', 'crew'])) {
                        switch ($filterColumn) {
                            case 'task_id':
                                $query->join('job_task', 'jobs.id', '=', 'job_task.job_id')->where('job_task.task_id', $filterValue);
                                break;
                            case 'assigned':
                                $query->where('assigned', 'like', '%'.$filterValue.'%');
                                break;
                            case 'customer_id':
                                $query->where('customer_id', $filterValue);
                                break;
                            case 'status':
                                $query->where('status', array_search($filterValue, Job::$apiStatusStrings));
                                break;
                            case 'site_name':
                                $query->where('sites.name', 'like', '%'.$filterValue.'%');
                                break;
                            case 'site_identifier':
                                $query->where('sites.identifier', 'like', '%'.$filterValue.'%');
                                break;
                            case 'crew':
                                $query->whereHas('users', function ($query) use ($filterValue) {
                                    $query->where('users.id', '=', $filterValue);
                                });
                                break;
                            default:
                                Log::error('Company:'.config('company.id').' AppController::jobList - Unknown filterColumn='.$filterColumn);
                                break;
                        }
                    }
                }
            }
        }

        $jobs = $query->orderBy($sortColumn, $sortDirection)->offset($start)->limit($limit)->select('jobs.*')->get();

        $jobInfo = [];

        foreach ($jobs as $idx => $job) {
            $jobInfo[] = $job->apiJobInfo();
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'jobs' => $jobInfo])->getContent();
        } else {
            return response()->json(['pass' => true, 'jobs' => $jobInfo]);
        }
    }

    public function jobView(int $job_id)
    {
        Log::info('AppJobController::jobView - job_id='.$job_id);
        if (! Auth::user()->can('company job read') && ! Auth::user()->can('company work read') && ! Auth::user()->can('client client-job read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        /*        if(!$job->mine()){
                    return response()->json(['pass'=>false,'error'=>'No Permissions']);
                }*/

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'job' => $job->apiJobInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'job' => $job->apiJobInfo()]);
        }
    }

    public function jobAdd(Request $request)
    {
        Log::info('AppJobController::jobAdd');

        return $this->jobUpdate($request, 0);
    }

    public function jobUpdate(Request $request, int $job_id)
    {
        Log::info('AppJobController::jobUpdate - job_id='.$job_id);
        if (! Auth::user()->can('company job write') && ! Auth::user()->can('client client-job write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        //        $data = $request->json()->all();

        if ($job_id == 0) {
            $job = new Job;
            $job->company_id = config('company.id');
            $job->status = Job::STATUS_CREATED;
            $job->billable = true;
            $job->watermark = true;
        } else {
            $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
            if (! $job) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter job_id='.$job_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter job_id='.$job_id], 422);
                }
            }
        }

        if (request()->has('status')) {
            $status = trim(request()->input('status'));
            if (! in_array($status, Job::$apiStatusStrings)) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter status='.$status])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter status='.$status], 422);
                }
            }
            $new_status = array_search($status, Job::$apiStatusStrings);
            $client_report_notification = ($new_status == Job::STATUS_CLOSED) && ($new_status != $job->status);
            $job->status = $new_status;
        } else {
            $client_report_notification = false;
        }

        if (request()->has('order')) {
            $job->job_order = intval(request()->input('order'));
        }

        if (request()->has('customer_id')) {
            $customer_id = request()->input('customer_id');
            $customer = Customer::find($customer_id);
            if (! $customer) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter customer_id='.$customer_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter customer_id='.$customer_id], 422);
                }
            }
            $job->customer_id = $customer_id;
        } elseif (! $job->customer_id) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter. The customer_id is required'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter. The customer_id is required'], 401);
            }
        }

        if (request()->has('site_id')) {
            $site_id = request()->input('site_id');
            if ($job_id) {
                $site = Site::find($site_id);
                if (! $site) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'error' => 'Invalid Parameter site_id='.$site_id])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'error' => 'Invalid Parameter site_id='.$site_id], 422);
                    }
                }
                $job->site_id = $site_id;
            } else {
                $site_ids = explode(',', $site_id);
                foreach ($site_ids as $site_id) {
                    $site = Site::find($site_id);
                    if (! $site) {
                        if ($this->versionLessThan('3.2.9')) {
                            return response()->json(['pass' => false, 'error' => 'Invalid Parameter site_id='.$site_id])->getContent();
                        } else {
                            return response()->json(['pass' => false, 'error' => 'Invalid Parameter site_id='.$site_id], 422);
                        }
                    }
                }
            }
        } elseif (! $job->site_id) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter. The site_id is required'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter. The site_id is required'], 422);
            }
        }

        if (request()->has('task_id')) {
            $task_id = request()->input('task_id');
            $task = Task::find($task_id);
            if (! $task) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter task_id='.$task_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter task_id='.$task_id], 422);
                }
            }
            $task_ids = [$task_id => ['task_order' => 0]];
            //            $job->task_ids = $tasks_ids;
        }

        if (request()->has('tasks')) {
            try {
                $tasks = json_decode(request()->input('tasks'));
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter tasks='.request()->input('tasks')])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter tasks='.request()->input('tasks')], 422);
                }
            }
            $task_ids = [];
            foreach ($tasks as $task) {
                $task_ids[$task->id] = ['task_order' => $task->order];
            }
        }

        if (request()->has('assigned')) {
            $assigned_date = request()->input('assigned');
            $assigned = (new Carbon($assigned_date))->format('Y-m-d');
            $job->assigned = $assigned;
        }

        if (request()->has('crew')) {
            $crew_ids = explode(',', request()->input('crew'));
        }

        if (request()->has('po_number')) {
            $po_number = trim(request()->input('po_number'));
            $job->po_number = $po_number;
        }

        if (request()->has('vehicle_id')) {
            $vehicle_id = intval(request()->input('vehicle_id'));
            $vehicle = Vehicle::find($vehicle_id);
            if ($vehicle) {
                $job->vehicle_id = $vehicle_id;
            } else {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter vehicle_id='.$vehicle_id])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Parameter vehicle_id='.$vehicle_id], 422);
                }
            }
        }

        if (request()->has('scope')) {
            $scope = trim(request()->input('scope'));
            $job->scope = $scope;
        }

        if (request()->has('notes')) {
            $notes = trim(request()->input('notes'));
            $job->notes = $notes;
        }

        try {
            if ($job_id) {
                $job->save();
                if ($job_id == 0) {
                    $job->job_order = $job->id;
                    $job->save();
                }
                if (isset($task_ids)) {
                    $job->tasks()->sync($task_ids);
                }
                if (isset($crew_ids)) {
                    $job->users()->sync($crew_ids);
                }
            } else {
                $jobs = [];
                foreach ($site_ids as $site_id) {
                    $multijob = clone $job;
                    $multijob->site_id = $site_id;
                    $multijob->save();
                    $jobs[] = $multijob;
                    if ($job_id == 0) {
                        $multijob->job_order = $multijob->id;
                        $multijob->save();
                    }
                    if (isset($task_ids)) {
                        $multijob->tasks()->sync($task_ids);
                    }
                    if (isset($crew_ids)) {
                        $multijob->users()->sync($crew_ids);
                    }
                }
            }
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
            }
        }

        if ($job_id) {
            if (isset($client_report_notification) && $client_report_notification) {
                foreach ($job->tasks as $task) {
                    $report = Report::where('job_id', $job->id)->where('task_id', $task->id)->orderby('updated_at', 'desc')->first();
                    if ($report) {
                        Notification::ReportReady(config('company.id'), $job->id, $task->id, $report->id, true);
                    }
                }
            }

            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => true, 'job' => $job->apiJobInfo()])->getContent();
            } else {
                return response()->json(['pass' => true, 'job' => $job->apiJobInfo()]);
            }
        } else {
            $jobInfos = [];
            foreach ($jobs as $job) {
                $jobInfos[] = $job->apiJobInfo();
            }
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => true, 'jobs' => $jobInfos])->getContent();
            } else {
                return response()->json(['pass' => true, 'jobs' => $jobInfos]);
            }
        }
    }

    public function jobDelete(int $job_id)
    {
        Log::info('AppJobController::jobDelete - job_id='.$job_id);
        if (! Auth::user()->can('company job write') && ! Auth::user()->can('client client-job write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }

        try {
            $job->delete();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameter Exception='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function jobAccept(int $job_id)
    {
        Log::info('AppJobController::jobAccept - job_id='.$job_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        if (! $job->mine()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if (! in_array(Job::STATUS_ACCEPTED, Job::$validStatus[$job->status])) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Accept'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Accept'], 422);
            }
        }

        try {
            $job->status = Job::STATUS_ACCEPTED;
            $job->save();
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
            }
        }

        return response()->json(['pass' => true]);
    }

    public function jobStart(Request $request, int $job_id)
    {
        Log::info('AppJobController::jobStart - job_id='.$job_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'position' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        if ($request->has('position')) {
            try {
                $position = json_decode($request->input('position'));
                if (! isset($position->latitude) || ! isset($position->longitude)) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'], 422);
                    }
                }
                $latitude = floatval($position->latitude);
                $longitude = floatval($position->longitude);
                Position::addLocation(Position::REASON_JOBSTARTED, $latitude, $longitude, $job_id);
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
                }
            }
        }

        $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        if (! $job->mine()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        if (! in_array(Job::STATUS_STARTED, Job::$validStatus[$job->status])) {
            if (! in_array(Job::STATUS_ACCEPTED, Job::$validStatus[$job->status])) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Re/Start'])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Re/Start'], 422);
                }
            }
        }

        try {
            $job->status = Job::STATUS_STARTED;
            if (! $job->started) {
                $job->started = now();
            }
            $job->save();
            /*            if(isset($job->tasks[0])){
                            $job->tasks()->syncWithoutDetaching([$job->tasks[0]->id=>['started'=>now()]]);
                        }  */
            Notification::JobStarted($job_id);
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function jobComplete(Request $request, int $job_id)
    {
        Log::info('AppJobController::jobComplete - job_id='.$job_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'position' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        if ($request->has('position')) {
            try {
                $position = json_decode($request->input('position'));
                if (! isset($position->latitude) || ! isset($position->longitude)) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'], 422);
                    }
                }
                $latitude = floatval($position->latitude);
                $longitude = floatval($position->longitude);
                Position::addLocation(Position::REASON_JOBCOMPLETED, $latitude, $longitude, $job_id);
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
                }
            }
        }

        $job = Job::where('id', $job_id)->where('company_id', config('company.id'))->first();
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        if (! $job->mine()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        if (! in_array(Job::STATUS_COMPLETED, Job::$validStatus[$job->status])) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Complete'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Job Status for Complete'], 422);
            }
        }

        try {
            $job->status = Job::STATUS_COMPLETED;
            $job->completed = now();
            $job->save();
            //            $job->tasks->wherePivotNull('completed')->syncWithoutDetaching();
            DB::table('job_task')->where('job_id', $job->id)->whereNull('completed')->update(['completed' => now()]);
            /*            if(isset($job->tasks[0])){
                            $job->tasks()->syncWithoutDetaching([$job->tasks[0]->id=>['completed'=>now()]]);
                        }   */
            Notification::JobCompleted($job_id);
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true])->getContent();
        } else {
            return response()->json(['pass' => true]);
        }
    }

    public function jobTask(int $job_id, int $task_id)
    {
        Log::info('AppJobController::jobTask - job_id='.$job_id.' task_id='.$task_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }

        foreach ($job->tasks as $task) {
            if ($task_id == $task->id) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => true, 'jobtask' => $job->apiJobTaskInfo($task)])->getContent();
                } else {
                    return response()->json(['pass' => true, 'jobtask' => $job->apiJobTaskInfo($task)]);
                }
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No task_id='.$task_id.' associated with job_id='.$job_id])->getContent();
        } else {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No task_id='.$task_id.' associated with job_id='.$job_id], 422);
        }
    }

    public function taskStart(Request $request, int $job_id, int $task_id)
    {
        Log::info('AppJobController::taskStart - job_id='.$job_id.' task_id='.$task_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'position' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        if ($request->has('position')) {
            try {
                $position = json_decode($request->input('position'));
                if (! isset($position->latitude) || ! isset($position->longitude)) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'], 422);
                    }
                }
                $latitude = floatval($position->latitude);
                $longitude = floatval($position->longitude);
                Position::addLocation(Position::REASON_TASKSTARTED, $latitude, $longitude, $job_id, $task_id);
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
                }
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        if (! $job->mine()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        try {
            if (! $job->started) {
                $job->started = now();
                $job->status = Job::STATUS_STARTED;
                $job->save();
            }
            $jobtask = DB::table('job_task')->where('job_id', $job_id)->where('task_id', $task_id)->first();
            if ($jobtask) {
                if (! $jobtask->started) {
                    $jobtask = DB::table('job_task')->where('job_id', $job_id)->where('task_id', $task_id)->update(['started' => now(), 'completed' => null]);
                } else {
                    $jobtask = DB::table('job_task')->where('job_id', $job_id)->where('task_id', $task_id)->update(['completed' => null]);
                }
                Notification::taskStarted($job_id, $task_id);
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => true])->getContent();
                } else {
                    return response()->json(['pass' => true]);
                }
            }/*
            foreach($job->tasks as $task){
                if($task_id == $task->id){
                    $job->tasks()->syncWithoutDetaching([$task_id=>['started'=>now(),'completed'=>null]]);
                    Notification::taskStarted($job_id, $task_id);
                    return response()->json(['pass'=>true]);
                }
            }*/
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error. error='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error. error='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => false, 'error' => 'No task_id='.$task_id.' for job_id='.$job_id])->getContent();
        } else {
            return response()->json(['pass' => false, 'error' => 'No task_id='.$task_id.' for job_id='.$job_id], 422);
        }
    }

    public function taskComplete(Request $request, int $job_id, int $task_id)
    {
        Log::info('AppJobController::taskComplete - job_id='.$job_id.' task_id='.$task_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $validator = Validator::make($request->all(), [
            'position' => ['json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        if ($request->has('position')) {
            try {
                $position = json_decode($request->input('position'));
                if (! isset($position->latitude) || ! isset($position->longitude)) {
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'])->getContent();
                    } else {
                        return response()->json(['pass' => false, 'Position requires "latitude" & "longitude" parameters'], 422);
                    }
                }
                $latitude = floatval($position->latitude);
                $longitude = floatval($position->longitude);
                Position::addLocation(Position::REASON_TASKCOMPLETED, $latitude, $longitude, $job_id, $task_id);
            } catch (Exception $e) {
                if ($this->versionLessThan('3.2.9')) {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()])->getContent();
                } else {
                    return response()->json(['pass' => false, 'error' => $e->getMessage()], 422);
                }
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        if (! $job->mine()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        try {
            foreach ($job->tasks as $task) {
                if ($task_id == $task->id) {
                    $job->tasks()->syncWithoutDetaching([$task_id => ['completed' => now()]]);
                    Notification::taskCompleted($job_id, $task_id);
                    if ($this->versionLessThan('3.2.9')) {
                        return response()->json(['pass' => true])->getContent();
                    } else {
                        return response()->json(['pass' => true]);
                    }
                }
            }
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error'], 422);
            }
        }

        return response()->json(['pass' => false, 'error' => 'No task_id='.$task_id.' for job_id='.$job_id]);
    }

    public function taskList()
    {
        Log::info('AppJobController::taskList');
        if (! Auth::user()->can('company task read')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions']);
        }

        $tasks = [];
        foreach (Task::where('company_id', config('company.id'))->where('enabled', 1)->get() as $task) {
            $tasks[] = $task->apiTaskInfo();
        }

        return response()->json(['pass' => true, 'tasks' => $tasks]);
    }

    public function taskView(int $task_id)
    {
        Log::info('AppJobController::taskView - task_id='.$task_id);
        if (! Auth::user()->can('company task read') && ! Auth::user()->can('company work read')) {
            return response()->json(['pass' => false, 'error' => 'No Permissions']);
        }

        $task = Task::find($task_id);
        if (! $task) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No task_id='.$task_id]);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'task' => $task->apiTaskInfo()])->getContent();
        } else {
            return response()->json(['pass' => true, 'task' => $task->apiTaskInfo()]);
        }
    }

    private function fieldInfo($field_id, $required, $show_title, $order, $version)
    {
        $field = Field::findorFail($field_id);

        $data = [
            'type' => 'field',
            'id' => $field->id,
            'input' => $field->apiType(),
            'required' => ($required == 1),
            'order' => $order,
        ];

        if ($show_title && ! empty($field->name)) {
            $data['name'] = $field->name;
        }
        if (! empty($field->description)) {
            $data['description'] = $field->description;
        }
        if (! empty($field->placeholder)) {
            $data['placeholder'] = $field->placeholder;
        }
        if (! empty($field->options)) {
            $data['options'] = $field->options;
        }

        return $data;
    }

    private function decisionInfo($decision_id, $required, $show_title, $order, $version)
    {
        $decision = Decision::findorFail($decision_id);

        switch ($version) {
            default:
            case 1:
                $data = ['type' => 'form', 'id' => $decision_id + 100000, 'order' => $order, 'heading' => true]; // fake form_id, but needs to be unique
                $order = 1;
                $formdata = [];
                foreach ($decision->options as $key => $form_id) {
                    if ($form_id) {
                        $dat = ['type' => 'form', 'id' => $form_id, 'order' => $order++, 'heading' => true];
                        $dat['form'] = $this->formInfo($form_id, $version);
                        $formdata[] = $dat;
                    }
                }
                $data['form'] = $formdata;

                break;

            case 2:
                $data = [
                    'type' => 'decision',
                    'id' => $decision->id,
                    'field_id' => $decision->field_id,
                    'options' => $decision->options,
                    'required' => ($required == 1),
                    'order' => $order,
                ];
                break;
        }

        return $data;
    }

    private function formInfo($form_id, $version)
    {
        $form = Form::findOrFail($form_id);
        $formData = [];

        foreach ($form->form_fields as $formfield) {
            switch ($formfield->fieldable_type) {
                case Form::class:
                    $data = ['type' => 'form', 'id' => $formfield->form->id, 'order' => $formfield->order, 'heading' => ($formfield->form->heading == 1)];
                    if (! empty($formfield->form->name)) {
                        $data['name'] = $formfield->form->name;
                    }
                    $data['form'] = $this->formInfo($formfield->fieldable_id, $version);
                    $formData[] = $data;
                    //    $formData[]=['type'=>'form','name'=>$formfield->form->name,'heading'=>$formfield->form->heading==1,'form'=>$this->formInfo($formfield->fieldable_id)];
                    break;

                case Field::class:
                    $formData[] = $this->fieldInfo($formfield->fieldable_id, $formfield->required, $formfield->show_title, $formfield->field_orderm, $version);
                    break;

                case Decision::class:
                    $formData[] = $this->decisionInfo($formfield->fieldable_id, $formfield->required, $formfield->show_title, $formfield->field_order, $version);
                    break;

                default:
                    Log::alert('Company:'.config('company.id').' AppController::formInfo -- unknown formfield type of :'.$formfield->fieldable_type.' for formfield id:'.$formfield->id);
                    break;
            }
        }

        return $formData;
    }

    public function formView($form_id)
    {
        Log::info('AppJobController::formView - form_id='.$form_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $form = Form::find($form_id);
        if (! $form) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No form_id='.$form_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No form_id='.$form_id], 422);
            }
        }

        try {
            $formdata = $this->formInfo($form_id, 2);
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Internal Error. Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Internal Error. Exception='.$e->getMessage()], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'lastUpdated' => $form->updated_at, 'id' => $form_id, 'form' => $formdata])->getContent();
        } else {
            return response()->json(['pass' => true, 'lastUpdated' => $form->updated_at, 'id' => $form_id, 'form' => $formdata]);
        }
    }

    private function getFieldAnswer(int $job_id, int $task_id, Field $field, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id)
    {
        $answer = Answer::findAnswer($job_id, $task_id, $field->id, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
        if ($answer) {
            switch ($field->field_type) {
                case Field::FIELDTYPE_SELECT:
                    if (isset($field->options['multiple']) && $field->options['multiple'] && isset($field->options['style']) && ($field->options['style'] == 'radio')) {
                        try {
                            $value = json_decode($answer->value, true);
                        } catch (Exception $e) {
                            $value = null;
                        }
                    } else {
                        if (is_int($answer->value)) {
                            $value = $answer->value;
                        } else {
                            try {
                                $value = json_decode($answer->value, true);
                            } catch (Exception $e) {
                                $value = null;
                            }
                        }
                    }
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

                case Field::FIELDTYPE_MEDIA:
                    $markup = null;
                    $other = null;
                    if (isset($field->options['multiple']) && $field->options['multiple']) {
                        try {
                            $media_ids = json_decode($answer->value, true);
                            if (! is_array($media_ids) && ! empty($media_ids)) {
                                $media_ids = [$media_ids];
                            }
                            $value = [];
                            foreach ($media_ids as $media_id) {
                                $media = Media::withTrashed()->find($media_id);
                                if ($media?->deleted_at) {
                                    Log::error('Company:'.config('company.id').' AppController::getFieldAnswer -- Answer.id='.$answer->id.' had deleted media_id='.$media->id);
                                    $media->deleted_at = null;
                                    $media->save();
                                }
                                $value[] = ['id' => $media->id, 'url' => $media->url, 'markup' => $media->markup];
                                if (empty($media->markup)) {
                                    $markup[] = new stdClass;
                                } else {
                                    $markup[] = $media->markup;
                                }
                            }
                            $comment = json_decode($answer->comment, true);
                        } catch (Exception $e) {
                            $value = [];
                            $comment = [];
                            $markup = [];
                        }

                    } else {
                        $media_id = $answer->value;
                        try {
                            if ($media_id && ! $answer->media) {
                                $media = Media::withTrashed()->find($media_id);
                                if ($media?->deleted_at) {
                                    Log::error('Company:'.config('company.id').' AppController::getFieldAnswer -- Answer.id='.$answer->id.' had deleted media_id='.$media->id);
                                    $media->deleted_at = null;
                                    $media->save();
                                    $answer->load('media');
                                }
                            }
                            $value = ['id' => $answer->value, 'url' => $answer->media->url, 'markup' => $answer->media->markup];
                            $markup = $answer->media->markup;
                        } catch (Exception $e) {
                            $value = [];
                            $markup = new stdClass;
                        }
                        $comment = $answer->comment;
                    }
                    break;

                case Field::FIELDTYPE_GROUNDINGLAYOUT:
                case Field::FIELDTYPE_BATTERYTEST:
                case Field::FIELDTYPE_ELECTRICALPLAN:
                    try {
                        $value = json_decode($answer->value, true);
                    } catch (Exception $e) {
                        $value = [];
                    }
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

                case Field::FIELDTYPE_ISSUELIST:
                case Field::FIELDTYPE_DELOADLIST:
                case Field::FIELDTYPE_BILLOFMATERIAL:
                    $value = [];
                    try {
                        $list = json_decode($answer->value, true);
                        if (! empty($list) && ! is_null($list)) {
                            foreach ($list as $issue_idx => $issue) {
                                if (isset($issue['photos']) && ! empty($issue['photos']) && ! is_null($issue['photos'])) {
                                    $list[$issue_idx]['photos'] = [];
                                    foreach ($issue['photos'] as $photo_idx => $photo_id) {
                                        if (is_array($photo_id)) {
                                            $photo_id = $photo_id['id'];
                                        }
                                        $media = Media::find($photo_id);
                                        if ($media) {
                                            $list[$issue_idx]['photos'][] = $this->mediaInfo($media);
                                        }
                                    }
                                }
                                $value[] = $list[$issue_idx];
                            }
                        }
                    } catch (Exception $e) {
                        Log::error('AppController::getFieldAnswer - Issue/Deload/BoM job_id='.$job_id.', task_id='.$task_id.', field_id='.$field->id.', value='.$answer->value.', error='.$e->getMessage());
                    }
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

                case Field::FIELDTYPE_DISTANCE:
                    $value = $answer->value;
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

                case Field::FIELDTYPE_PIPE:
                    try {
                        $value = json_decode($answer->value, true);
                    } catch (Exception $e) {
                        $value = [];
                    }
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

                default:
                    $value = $answer->value;
                    $comment = $answer->comment;
                    $other = $answer->other;
                    break;

            }
            $ans = ['field_id' => $field->id, 'value' => $value, 'other' => $other, 'comment' => $comment, 'antenna_id' => $antenna_id, 'port_id' => $port_id, 'radio_id' => $radio_id, 'microwave_id' => $microwave_id, 'fwa_id' => $fwa_id];
            if ($answer) {
                $ans['lastUpdated'] = $answer->updated_at;
            }
            if (isset($markup) && $markup) {
                $ans['markup'] = $markup;
            }

            return $ans;
        } else {
            return null;
        }

    }

    private function mediaInfo($media)
    {
        Log::info('AppJobController::mediaInfo - media_id='.$media->id);
        if (! $media) {
            return null;
        }

        return [
            'id' => $media->id,
            'use' => $media->mediaUsage(),
            'name' => $media->name,
            'url' => $media->url,
            'markup' => $media->markup,
            's3status' => $media->s3StatusString(),
            'pending' => $media->s3status === Media::S3STATUS_PENDING,
        ];
    }

    private function getFormAnswers($job_id, $task_id, $form, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id)
    {
        $answers = [];
        foreach ($form->form_fields as $formfield) {
            switch ($formfield->fieldable_type) {
                case Form::class:
                    $answer = $this->getFormAnswers($job_id, $task_id, $formfield->form, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
                    if (! empty($answer)) {
                        $answers = array_merge($answers, $answer);
                    }
                    break;

                case Field::class:
                    $ans = $this->getFieldAnswer($job_id, $task_id, $formfield->field, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
                    if ($ans) {
                        $answers[] = $ans;
                    }
                    break;

                case Decision::class:
                    $decision_field = $formfield->decision->field;
                    if ($decision_field) {
                        $decisionAnswer = Answer::findAnswer($job_id, $task_id, $decision_field->id, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
                        if ($decisionAnswer) {
                            $json_value = json_decode($decisionAnswer->value, true);
                            if ((isset($decision_field->options['multiple']) && $decision_field->options['multiple']) || is_array($json_value)) {
                                $decisionAnswers = array_keys($json_value);
                            } else {
                                $decisionAnswers = [$json_value];
                            }
                            foreach ($formfield->decision->options as $decision_key => $decision_form_id) {
                                if (in_array($decision_key, $decisionAnswers)) {
                                    $decision_form = Form::Find($decision_form_id);
                                    if ($decision_form) {
                                        $answer = $this->getFormAnswers($job_id, $task_id, $decision_form, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
                                        if (! empty($answer)) {
                                            $answers = array_merge($answers, $answer);
                                        }
                                    }
                                }
                            }
                        }
                    }
                    break;

                default:
                    Log::alert('Company:'.config('company.id').' AppController::getFormAnswers -- unknown formfield type of :'.$formfield->fieldable_type.' for formfield id:'.$formfield->id);
                    break;
            }
        }

        return $answers;
    }

    private static function addForm($forms, $form_id)
    {
        foreach ($forms as $form_entry) {
            if ($form_entry['form_id'] == $form_id) {
                return $forms;
            }
        }
        $form = Form::find($form_id);
        if ($form) {
            $forms[] = ['form_id' => $form_id, 'lastUpdated' => $form->updated_at];
        }

        return $forms;
    }

    public function formList()
    {
        Log::info('AppJobController::formList');
        $forms = [];

        foreach (Task::where('company_id', config('company.id'))->get() as $task) {
            $forms = self::addForm($forms, $task->form_id);
            $forms = self::addForm($forms, $task->antenna_form_id);
            $forms = self::addForm($forms, $task->port_form_id);
            $forms = self::addForm($forms, $task->radio_form_id);
            $forms = self::addForm($forms, $task->microwave_form_id);
            $forms = self::addForm($forms, $task->fwa_form_id);
            $forms = self::addForm($forms, $task->appendix_form_id);
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'forms' => $forms])->getContent();
        } else {
            return response()->json(['pass' => true, 'forms' => $forms]);
        }
    }

    private function formAnswerUpdate($job_id, $form_id, $updates = [])
    {
        Log::info('AppJobController::formAnswerUpdate - job_id='.$job_id.' form_id='.$form_id);
        $subform_ids = FormField::where('form_id', $form_id)->where('fieldable_type', Form::class)->pluck('fieldable_id')->toArray();
        foreach ($subform_ids as $subform_id) {
            $updates = $this->formAnswerUpdate($job_id, $subform_id, $updates);
        }

        $decision_ids = FormField::where('form_id', $form_id)->where('fieldable_type', Decision::class)->pluck('fieldable_id')->toArray();
        foreach ($decision_ids as $decision_id) {
            $decision = Decision::findOrFail($decision_id);

        }

        $field_ids = FormField::where('form_id', $form_id)->where('fieldable_type', Field::class)->pluck('fieldable_id')->toArray();
        $lastAnswer = Answer::where('job_id', $job_id)->whereIn('field_id', $field_ids)->orderBy('updated_at', 'desc')->pluck('updated_at')->first();
        $updates[] = ['form_id' => $form_id, 'lastAnswer' => $lastAnswer];

        return $updates;
    }

    public function answerUpdates(int $job_id)
    {
        Log::info('AppJobController::answerUpdates - job_id='.$job_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        $task = $job->getTask();
        if (! $task) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No task(s) for job'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No task(s) for job'], 422);
            }
        }

        $updates = [];
        $updates = $this->formAnswerUpdate($job_id, $task->form_id, $updates);
        $updates = $this->formAnswerUpdate($job_id, $task->antenna_form_id, $updates);
        $updates = $this->formAnswerUpdate($job_id, $task->port_form_id, $updates);
        $updates = $this->formAnswerUpdate($job_id, $task->radio_form_id, $updates);
        $updates = $this->formAnswerUpdate($job_id, $task->appendix_form_id, $updates);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'updates' => $updates])->getContent();
        } else {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'updates' => $updates]);
        }
    }

    private function formAnswers(int $form_id, int $job_id, int $task_id, int $antenna_id = 0, int $port_id = 0, int $radio_id = 0, int $microwave_id = 0, int $fwa_id = 0)
    {
        $form = Form::find($form_id);
        if ($form) {
            return $this->getFormAnswers($job_id, $task_id, $form, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);
        } else {
            return [];
        }
    }

    public function answersAll(int $job_id)
    {
        Log::info('AppJobController::answersAll - job_id='.$job_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }

        $answers = [];

        foreach ($job->tasks as $task) {

            $answers = array_merge($answers, $this->formAnswers($task->form_id, $job_id, $task->id));

            if ($task->appendix_form_id) {
                $answers = array_merge($answers, $this->formAnswers($task->appendix_form_id, $job_id, $task->id));
            }

            if ($task->antenna_form_id || $task->port_form_id || $task->radio_form_id) {
                foreach ($job->site->antennas as $antenna) {
                    if ($task->antenna_form_id) {
                        $answers = array_merge($answers, $this->formAnswers($task->antenna_form_id, $job_id, $task->id, $antenna->id));
                    }
                    if ($task->port_form_id) {
                        foreach ($antenna->ports as $port) {
                            $answers = array_merge($answers, $this->formAnswers($task->port_form_id, $job_id, $task->id, $antenna->id, $port->id));
                        }
                    }
                    if ($task->radio_form_id) {
                        foreach ($antenna->radios as $radio) {
                            $answers = array_merge($answers, $this->formAnswers($task->radio_form_id, $job_id, $task->id, $antenna->id, 0, $radio->id));
                        }
                    }
                }
            }

            if ($task->microwave_form_id) {
                foreach ($job->site->microwaves as $microwave) {
                    $answers = array_merge($answers, $this->formAnswers($task->microwave_form_id, $job_id, $task->id, 0, 0, 0, $microwave->id));
                }
            }

            if ($task->fwa_form_id) {
                foreach ($job->site->fixedWirelessAccess as $fwaRow) {
                    $answers = array_merge($answers, $this->formAnswers($task->fwa_form_id, $job_id, $task->id, 0, 0, 0, 0, $fwaRow->id));
                }
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'answers' => $answers])->getContent();
        } else {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'answers' => $answers]);
        }
    }

    public function answerFieldV3(int $job_id, int $task_id, int $field_id)
    {
        Log::info('AppJobController::answerFieldV3 - job_id='.$job_id.' task_id='.$task_id.' field_id='.$field_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        $field = Field::find($field_id);
        if (! $field) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No field_id='.$field_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No field_id='.$field_id], 422);
            }
        }

        if (request()->has('antenna_id')) {
            $antenna_id = request()->input('antenna_id');
        } else {
            $antenna_id = 0;
        }
        if (request()->has('port_id')) {
            $port_id = request()->input('port_id');
        } else {
            $port_id = 0;
        }
        if (request()->has('radio_id')) {
            $radio_id = request()->input('radio_id');
        } else {
            $radio_id = 0;
        }
        if (request()->has('microwave_id')) {
            $microwave_id = request()->input('microwave_id');
        } else {
            $microwave_id = 0;
        }
        if (request()->has('fwa_id')) {
            $fwa_id = request()->input('fwa_id');
        } else {
            $fwa_id = 0;
        }

        $answer = $this->getFieldAnswer($job_id, $task_id, $field, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'task_id' => $task_id, 'field_id' => $field_id, 'answer' => $answer])->getContent();
        } else {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'task_id' => $task_id, 'field_id' => $field_id, 'answer' => $answer]);
        }
    }

    public function answerField(int $job_id, int $field_id)
    {
        Log::info('AppJobController::answerField - job_id='.$job_id.' field_id='.$field_id);
        $this->answerField($job_id, 0, $field_id);
    }

    public function answerForm(int $job_id, int $form_id)
    {
        Log::info('AppJobController::answerForm - job_id='.$job_id.' form_id='.$form_id);
        if (! Auth::user()->can('company work read')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        $job = Job::find($job_id);
        if (! $job) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No job_id='.$job_id], 422);
            }
        }
        $task = $job->getTask();
        if (! $task) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No task(s) for job_id='.$job_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No task(s) for job_id='.$job_id], 422);
            }
        }
        $form = Form::find($form_id);
        if (! $form) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No form_id='.$form_id])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters No form_id='.$form_id], 422);
            }
        }

        if (request()->has('antenna_id')) {
            $antenna_id = request()->input('antenna_id');
        } else {
            $antenna_id = 0;
        }
        if (request()->has('port_id')) {
            $port_id = request()->input('port_id');
        } else {
            $port_id = 0;
        }
        if (request()->has('radio_id')) {
            $radio_id = request()->input('radio_id');
        } else {
            $radio_id = 0;
        }
        if (request()->has('microwave_id')) {
            $microwave_id = request()->input('microwave_id');
        } else {
            $microwave_id = 0;
        }
        if (request()->has('fwa_id')) {
            $fwa_id = request()->input('fwa_id');
        } else {
            $fwa_id = 0;
        }

        $answers = $this->getFormAnswers($job_id, $task->id, $form, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'form_id' => $form_id, 'answers' => $answers])->getContent();
        } else {
            return response()->json(['pass' => true, 'job_id' => $job_id, 'form_id' => $form_id, 'answers' => $answers]);
        }
    }

    private function saveField(Request $request, Job $job, Task $task, int $field_id, int $antenna_id, int $port_id, int $radio_id, int $microwave_id, int $fwa_id, $value, $other, $comment)
    {
        Log::info('AppJobController::saveField - job_id='.$job->id.', task_id='.$task->id.', field_id='.$field_id.', antenna_id='.$antenna_id.', port_id='.$port_id.', radio_id='.$radio_id.', microwave_id='.$microwave_id.', fwa_id='.$fwa_id.', value='.$value.', other='.$other.', comment='.$comment);
        $answer = Answer::findAnswer($job->id, $task->id, $field_id, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id);

        $field = Field::find($field_id);
        if ($antenna_id) {
            $antenna = Antenna::find($antenna_id);
        }

        if (! $answer) {
            $answer = new Answer;
            $answer->company_id = config('company.id');
            $answer->user_id = Auth::id();
            $answer->job_id = $job->id;
            $answer->task_id = $task->id;
            $answer->field_id = $field_id;
            $answer->site_id = $job->site_id;
            $answer->antenna_id = $antenna_id;
            $answer->port_id = $port_id;
            $answer->radio_id = $radio_id;
            $answer->microwave_id = $microwave_id;
            $answer->fwa_id = $fwa_id;
            $answer->source = Answer::SOURCE_APP_V2;
        } else {
            $answer->source = Answer::SOURCE_APP_V2;
        }

        $media_updates = [];

        switch ($field->field_type) {
            case Field::FIELDTYPE_SELECT:
                if (isset($field->options['multiple']) && $field->options['multiple']) {
                    $select = [];
                    $options = explode(',', $value);
                    if (isset($field->options['select'])) {
                        foreach ($field->options['select'] as $option) {
                            if (in_array($option['slug'], $options)) {
                                $select[$option['slug']] = true;
                            }
                        }
                    }
                    $answer->value = json_encode($select);
                } else {
                    if (isset($field->options['select'])) {
                        foreach ($field->options['select'] as $option) {
                            if ($value == $option['slug']) {
                                $answer->value = json_encode($value);
                            }
                        }
                    }
                }
                $answer->comment = $comment;
                $answer->other = $other;
                break;

            case Field::FIELDTYPE_MEDIA:
                if ($task->task_type == Task::TYPE_VEHICLE_MAINTENANCE) {
                    if ($job->vehicle) {
                        $name = $job->vehicle->identifier();
                    } else {
                        $name = 'Vehicle';
                    }
                } else {
                    if ($antenna_id) {
                        $name = $antenna->name($job->site->identifier);
                    } else {
                        $name = $job->site->identifier;
                    }
                }

                if (isset($field->options['multiple']) && $field->options['multiple']) {
                    try {
                        if (is_array($value)) {
                            $new_media_ids = $value;
                        } else {
                            $new_media_ids = json_decode($value, true);
                            if (! $new_media_ids) {
                                $new_media_ids = [];
                            } elseif (! is_array($new_media_ids)) {
                                $new_media_ids = [$new_media_ids];
                            }
                        }
                        $existing_media_ids = json_decode($answer->value, true);
                        if (! is_array($existing_media_ids)) {
                            $existing_media_ids = [$existing_media_ids];
                        }
                    } catch (Exception $e) {
                        Log::error('Company:'.config('company.id').' AppController::saveField -- json decode failed new="'.$value.'", old="'.$answer->value.'"');
                        $new_media_ids = [];
                        $existing_media_ids = [];
                    }
                    if (! $existing_media_ids) {
                        $existing_media_ids = [];
                    }

                    try {
                        if (! is_array($comment)) {
                            $comment = json_decode($comment, true);
                        }
                    } catch (Exception $e) {
                        $comment = [];
                    }

                    $delete_ids = array_diff($existing_media_ids, $new_media_ids);
                    foreach ($delete_ids as $media_id) {
                        Media::delete_file($media_id);
                    }
                    if (empty($new_media_ids)) {
                        Log::warning('Company:'.config('company.id').' AppController::saveField -- Answer.id='.$answer->id.' deleted because no media.');
                        $answer->delete();

                        return true;
                    }
                    foreach ($new_media_ids as $idx => $check_media_id) {
                        $checkMedia = Media::withTrashed()->find($check_media_id);
                        if (! $checkMedia) {
                            Log::error('Company:'.config('company.id').' AppController::saveField -- Answer.id='.$answer->id.' no such media_id='.$check_media_id);
                            unset($new_media_ids[$idx]);
                        } elseif ($checkMedia->deleted_at) {
                            Log::error('Company:'.config('company.id').' AppController::saveField -- Answer.id='.$answer->id.' had deleted media_id='.$check_media_id);
                            $checkMedia->deleted_at = null;
                            $checkMedia->save();
                        } else {
                            $checkMedia->setName($name, $job->watermark);
                        }
                    }
                    $answer->value = json_encode($new_media_ids);
                    $answer->comment = json_encode($comment);
                    $media_updates = $new_media_ids;

                } else {
                    if ($answer->value == $value) {
                        // leave it
                    } elseif (empty($answer->value)) {
                        $answer->value = intval($value);  // just assign the new one regardless if it is blank
                    } elseif (empty($value)) {
                        try {
                            $answer->media->deleteMedia();
                        } catch (Exception $e) {
                            Log::warning('Company:'.config('company.id').' AppController::saveField - deleteMedia failed for answer_id='.$answer->id.', error='.$e->getMessage());
                        }
                        try {
                            $answer->delete();
                        } catch (Exception $e) {
                            Log::warning('Company:'.config('company.id').' AppController::saveField - answer delete failed for answer_id='.$answer->id.', error='.$e->getMessage());
                        }
                    } else {
                        if ($answer->media) {
                            try {
                                // We are supposed to delete first then add new.  Figure this out
                                Log::error('Company:'.config('company.id').' AppController::saveField -- changing Media for answer_id='.$answer->id.', new media_id='.$value.', deleting old media_id='.$answer->value);
                                $answer->media->deleteMedia();  // delete the old
                            } catch (Exception $e) {
                                Log::warning('Company:'.config('company.id').' AppController::saveField - deleteMedia failed when changing media for answer_id='.$answer->id.', error='.$e->getMessage());
                            }
                        }
                        $answer->value = intval($value);    // set the new one
                    }
                    $media = Media::find($answer->value);
                    if ($media) {
                        if (! $answer->id) {
                            $media->setName($name, $job->watermark);
                        } else {
                            $media->save();
                        }
                    } else {
                        return 'No such Media';
                    }
                    $media_updates = [$answer->value];
                }
                $answer->comment = $comment;
                $answer->other = $other;
                break;

            case Field::FIELDTYPE_GROUNDINGLAYOUT:
            case Field::FIELDTYPE_ISSUELIST:
            case Field::FIELDTYPE_DELOADLIST:
            case Field::FIELDTYPE_BATTERYTEST:
            case Field::FIELDTYPE_ELECTRICALPLAN:
            case Field::FIELDTYPE_PIPE:
            case Field::FIELDTYPE_BILLOFMATERIAL:
                try {
                    //    $json = json_decode($value, true, 512, JSON_THROW_ON_ERROR);//  Just a test
                    if (is_array($value)) {
                        $value = json_encode($value);
                    }
                    $answer->value = $value;
                } catch (Exception $e) {
                    Log::error('Company:'.config('company.id').' AppController::saveField - Could not encode JSON for job_id='.$job->id.' task_id='.$task->id.' field_id='.$field_id);

                    return 'Could not encode JSON';
                    //    return response()->json(['pass'=>false,'error'=>'Invalid JSON Value');
                }
                $answer->comment = $comment;
                $answer->other = $other;
                break;

            default:
                $answer->value = $value;
                $answer->comment = $comment;
                $answer->other = $other;
                break;

        }

        try {
            $answer->save();
            $answer->job->firstLast($task->id);
        } catch (Exception $e) {
            Log::error('Company:'.config('company.id').' AppController::saveField - Could not save job_id='.$job->id.' task_id='.$task->id.' field_id='.$field_id);

            return $e->getMessage();
        }
        $answer->updateMedia($media_updates);

        return true;
    }

    public function answerSaveField(Request $request, int $job_id, int $task_id, int $field_id)
    {
        Log::info('AppJobController::answerSaveField - job_id='.$job_id.' task_id='.$task_id.' field_id='.$field_id);
        if (! Auth::user()->can('company work write')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 422);
            }
        }

        $validator = Validator::make($request->all(), [
            'value' => ['required'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        $value = request()->input('value');

        try {
            $job = Job::findorFail($job_id);
            $task = Task::findOrFail($task_id);
            //    $form = Form::findOrFail($form_id);
            $field = Field::findOrFail($field_id);

            if (request()->has('antenna_id')) {
                $antenna_id = request()->input('antenna_id');
                $antenna = Antenna::findOrFail($antenna_id);
            } else {
                $antenna_id = 0;
            }
            if (request()->has('port_id')) {
                $port_id = request()->input('port_id');
                $port = Port::findOrFail($port_id);
            } else {
                $port_id = 0;
            }
            if (request()->has('radio_id')) {
                $radio_id = request()->input('radio_id');
                $radio = Radio::findOrFail($radio_id);
            } else {
                $radio_id = 0;
            }
            if (request()->has('microwave_id')) {
                $microwave_id = request()->input('microwave_id');
                $microwave = Microwave::findOrFail($microwave_id);
            } else {
                $microwave_id = 0;
            }
            if (request()->has('fwa_id')) {
                $fwa_id = request()->input('fwa_id');
                $fwa = FixedWirelessAccess::findOrFail($fwa_id);
            } else {
                $fwa_id = 0;
            }

        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Exception='.$e->getMessage()], 401);
            }
        }

        if (! $job->myActiveJob()) {
            //            return response()->json(['pass'=>false,'error'=>'No Permissions']);
        }

        if (request()->has('other')) {
            $other = request()->input('other');
        } else {
            $other = null;
        }
        if (request()->has('comment')) {
            $comment = request()->input('comment');
        } else {
            $comment = null;
        }

        $result = $this->saveField($request, $job, $task, $field_id, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id, $value, $other, $comment);

        if ($result !== true) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $result])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $result], 422);
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'field_id' => $field_id])->getContent();
        } else {
            return response()->json(['pass' => true, 'field_id' => $field_id]);
        }
    }

    public function answerSaveMultiple(Request $request, int $job_id)
    {
        Log::info('AppJobController::answerSaveMultiple - job_id='.$job_id);
        $validator = Validator::make($request->all(), [
            'values' => ['required', 'json'],
        ]);

        if ($validator->fails()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 200)->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => $validator->errors()], 422);
            }
        }

        try {
            $job = Job::findorFail($job_id);

            if (request()->has('antenna_id')) {
                $antenna_id = request()->input('antenna_id');
                $antenna = Antenna::findOrFail($antenna_id);
            } else {
                $antenna_id = 0;
            }
            if (request()->has('port_id')) {
                $port_id = request()->input('port_id');
                $port = Port::findOrFail($port_id);
            } else {
                $port_id = 0;
            }
            if (request()->has('radio_id')) {
                $radio_id = request()->input('radio_id');
                $radio = Radio::findOrFail($radio_id);
            } else {
                $radio_id = 0;
            }
            if (request()->has('microwave_id')) {
                $microwave_id = request()->input('microwave_id');
                $microwave = Microwave::findOrFail($microwave_id);
            } else {
                $microwave_id = 0;
            }
            if (request()->has('fwa_id')) {
                $fwa_id = request()->input('fwa_id');
                $fwa = FixedWirelessAccess::findOrFail($fwa_id);
            } else {
                $fwa_id = 0;
            }

        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. Exception='.$e->getMessage()], 401);
            }
        }

        if (! request()->has('values')) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. "values" is required"'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid Parameters. "values" is required"'], 422);
            }
        }

        if (! $job->myActiveJob()) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'No Permissions'])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'No Permissions'], 401);
            }
        }

        try {
            $values = json_decode(request()->input('values'), true);
        } catch (Exception $e) {
            if ($this->versionLessThan('3.2.9')) {
                return response()->json(['pass' => false, 'error' => 'Invalid JSON Parameters. Exception='.$e->getMessage()])->getContent();
            } else {
                return response()->json(['pass' => false, 'error' => 'Invalid JSON Parameters. Exception='.$e->getMessage()], 422);
            }

        }

        $passed = [];
        $errors = [];
        foreach ($values as $fieldValue) {
            if (isset($fieldValue['task_id']) && isset($fieldValue['field_id']) && isset($fieldValue['value'])) {
                $task_id = intval($fieldValue['task_id']);
                $task = Task::findOrFail($task_id);
                //    $form_id = intval($fieldValue['form_id']);
                $field_id = intval($fieldValue['field_id']);
                $other = isset($fieldValue['other']) ? $fieldValue['other'] : '';
                $comment = isset($fieldValue['comment']) ? $fieldValue['comment'] : '';
                $value = $fieldValue['value'];
                $result = $this->saveField($request, $job, $task, $field_id, $antenna_id, $port_id, $radio_id, $microwave_id, $fwa_id, $value, $other, $comment);
                if ($result === true) {
                    $passed[] = $field_id;
                } else {
                    $errors[] = ['field_id' => $field_id, 'error' => $result];
                }
            }
        }

        if ($this->versionLessThan('3.2.9')) {
            return response()->json(['pass' => true, 'passed' => $passed, 'errors' => $errors])->getContent();
        } else {
            return response()->json(['pass' => true, 'passed' => $passed, 'errors' => $errors]);
        }
    }

    public function jobBatch(Request $request)
    {
        Log::info('AppJobController::jobBatch');
        $job_ids = request()->input('job_ids');
        if (! $job_ids) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. "job_ids" is required"'], 422);
        }

        $jobs = Job::whereIn('id', $job_ids)->get();
        if (! $jobs) {
            return response()->json(['pass' => false, 'error' => 'Invalid Parameters. No jobs found"'], 422);
        }

        $job_info = [];
        foreach ($jobs as $job) {
            $job_info[] = $job->apiJobInfo();
        }

        return response()->json(['pass' => true, 'jobs' => $job_info]);
    }

    public function forms(Request $request)
    {
        Log::info('AppJobController::forms');

        foreach (Form::all() as $form) {
            $form_info[] = $form->apiFormInfo();
        }

        return response()->json(['pass' => true, 'forms' => $form_info]);
    }
}
