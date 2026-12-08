@extends('backend.layout.app')

@section('content')
<div class="container-fluid py-3">

<div class="aiz-titlebar mt-2 mb-3">
    <div class="row align-items-center">
        <div class="col-md-6">
            <h1 class="h3">Roles &amp; Permissions</h1>
            <p class="text-muted mb-0">Control what each person can see and do.</p>
        </div>
        @can('add staff role')
        <div class="col-md-6 text-end">
            <a href="{{ route('roles.create') }}" class="btn btn-info btn-sm">
                <i class="fas fa-plus me-1"></i> Add New Role
            </a>
        </div>
        @endcan
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Roles</h5>
    </div>
    <div class="card-body">
        <ul class="text-muted small">
            <li><strong>Owner / Landlord:</strong> Access to assigned properties, tenancies, rent, compliance and repairs.</li>
            <li><strong>Tenant:</strong> Access limited to their own property, tenancy, payments, documents and reported issues.</li>
            <li><strong>Contractor:</strong> Access limited to assigned jobs, visit details, updates and invoice uploads.</li>
            <li><strong>Staff:</strong> Permissions configured by a workspace administrator.</li>
        </ul>
        <p class="small text-muted">Permission levels: View, Create, Edit, Approve, Delete.</p>
        <table class="rs-stack-table table table-bordered table-striped align-middle">
            <thead class="table-light">
                <tr>
                    <th width="10%">#</th>
                    <th>Name</th>
                    <th class="text-end" width="15%">Options</th>
                </tr>
            </thead>
            <tbody>
                @foreach($roles as $key => $role)
                <tr>
                    <td data-label="#">{{ ($key + 1) + ($roles->currentPage() - 1) * $roles->perPage() }}</td>
                    <td class="rs-stack-title" data-label="Name">{{ $role->name }}</td>
                    <td class="rs-stack-actions d-flex text-end">
                        @can('edit staff role')
                        <a href="{{ route('roles.edit', ['id' => $role->id, 'lang' => env('DEFAULT_LANGUAGE')]) }}" class="btn btn-outline-primary btn-sm rounded-circle" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        @endcan
                        @if($role->id != 1 && auth()->user()->can('delete staff role'))
                        <form action="{{ route('roles.destroy', $role->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this role?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm rounded-circle" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-3">
            {{ $roles->appends(request()->input())->links() }}
        </div>
    </div>
</div>

</div>
@endsection

@section('modal')
    @include('backend.modals.delete_modal')
@endsection
