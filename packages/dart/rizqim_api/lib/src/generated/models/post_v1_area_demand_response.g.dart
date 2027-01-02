// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_area_demand_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1AreaDemandResponse _$PostV1AreaDemandResponseFromJson(
  Map<String, dynamic> json,
) => PostV1AreaDemandResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data22.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$PostV1AreaDemandResponseToJson(
  PostV1AreaDemandResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
