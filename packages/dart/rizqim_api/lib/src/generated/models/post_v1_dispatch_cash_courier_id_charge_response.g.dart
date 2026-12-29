// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_cash_courier_id_charge_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCashCourierIdChargeResponse
_$PostV1DispatchCashCourierIdChargeResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchCashCourierIdChargeResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data36.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchCashCourierIdChargeResponseToJson(
  PostV1DispatchCashCourierIdChargeResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
