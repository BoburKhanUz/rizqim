// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_cancellations_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsCancellationsResponse
_$GetV1OwnerReportsCancellationsResponseFromJson(Map<String, dynamic> json) =>
    GetV1OwnerReportsCancellationsResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data215.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$GetV1OwnerReportsCancellationsResponseToJson(
  GetV1OwnerReportsCancellationsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
