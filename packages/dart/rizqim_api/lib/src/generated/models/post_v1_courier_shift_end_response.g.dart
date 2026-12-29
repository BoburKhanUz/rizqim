// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_courier_shift_end_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1CourierShiftEndResponse _$PostV1CourierShiftEndResponseFromJson(
  Map<String, dynamic> json,
) => PostV1CourierShiftEndResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data22.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1CourierShiftEndResponseToJson(
  PostV1CourierShiftEndResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
