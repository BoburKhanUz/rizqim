// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_courier_cash_courier_id_payout_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosCourierCashCourierIdPayoutResponse
_$PostV1PosCourierCashCourierIdPayoutResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosCourierCashCourierIdPayoutResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data399.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosCourierCashCourierIdPayoutResponseToJson(
  PostV1PosCourierCashCourierIdPayoutResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
