// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_cash_courier_id_receive_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCashCourierIdReceiveResponse
_$PostV1DispatchCashCourierIdReceiveResponseFromJson(
  Map<String, dynamic> json,
) => PostV1DispatchCashCourierIdReceiveResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data42.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1DispatchCashCourierIdReceiveResponseToJson(
  PostV1DispatchCashCourierIdReceiveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
