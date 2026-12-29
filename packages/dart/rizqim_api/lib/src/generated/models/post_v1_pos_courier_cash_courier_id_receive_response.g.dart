// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_courier_cash_courier_id_receive_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosCourierCashCourierIdReceiveResponse
_$PostV1PosCourierCashCourierIdReceiveResponseFromJson(
  Map<String, dynamic> json,
) => PostV1PosCourierCashCourierIdReceiveResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data407.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1PosCourierCashCourierIdReceiveResponseToJson(
  PostV1PosCourierCashCourierIdReceiveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
