// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_dispatch_couriers_id_shift_end_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1DispatchCouriersIdShiftEndResponse
_$PostV1DispatchCouriersIdShiftEndResponseFromJson(Map<String, dynamic> json) =>
    PostV1DispatchCouriersIdShiftEndResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data34.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1DispatchCouriersIdShiftEndResponseToJson(
  PostV1DispatchCouriersIdShiftEndResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
