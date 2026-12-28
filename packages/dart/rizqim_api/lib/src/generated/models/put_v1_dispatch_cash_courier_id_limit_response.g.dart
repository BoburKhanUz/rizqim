// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'put_v1_dispatch_cash_courier_id_limit_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PutV1DispatchCashCourierIdLimitResponse
_$PutV1DispatchCashCourierIdLimitResponseFromJson(Map<String, dynamic> json) =>
    PutV1DispatchCashCourierIdLimitResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data38.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PutV1DispatchCashCourierIdLimitResponseToJson(
  PutV1DispatchCashCourierIdLimitResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
