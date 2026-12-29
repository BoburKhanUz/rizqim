// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_cash_courier_id_entries_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchCashCourierIdEntriesResponse
_$GetV1DispatchCashCourierIdEntriesResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchCashCourierIdEntriesResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data37.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1DispatchCashCourierIdEntriesResponseToJson(
  GetV1DispatchCashCourierIdEntriesResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
