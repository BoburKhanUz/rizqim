// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_owner_reports_profit_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1OwnerReportsProfitResponse _$GetV1OwnerReportsProfitResponseFromJson(
  Map<String, dynamic> json,
) => GetV1OwnerReportsProfitResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data226.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1OwnerReportsProfitResponseToJson(
  GetV1OwnerReportsProfitResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
