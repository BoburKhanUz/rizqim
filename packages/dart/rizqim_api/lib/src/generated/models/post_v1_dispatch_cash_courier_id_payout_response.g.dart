// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_cash_courier_id_payout_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCashCourierIdPayoutResponse
_$PostV1DispatchCashCourierIdPayoutResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchCashCourierIdPayoutResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data40.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchCashCourierIdPayoutResponseToJson(
  PostV1DispatchCashCourierIdPayoutResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
