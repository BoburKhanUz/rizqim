// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_day_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsDayResponse _$GetV1OwnerReportsDayResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsDayResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data193.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsDayResponseToJson(
  GetV1OwnerReportsDayResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
