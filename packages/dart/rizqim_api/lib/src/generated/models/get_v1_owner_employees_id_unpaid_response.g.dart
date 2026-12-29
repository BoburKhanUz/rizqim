// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_employees_id_unpaid_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerEmployeesIdUnpaidResponse
_$GetV1OwnerEmployeesIdUnpaidResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerEmployeesIdUnpaidResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data162.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerEmployeesIdUnpaidResponseToJson(
  GetV1OwnerEmployeesIdUnpaidResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
