// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'delete_v1_area_demand_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DeleteV1AreaDemandResponse _$DeleteV1AreaDemandResponseFromJson(
  Map<String, dynamic> json,
) => DeleteV1AreaDemandResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data23.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$DeleteV1AreaDemandResponseToJson(
  DeleteV1AreaDemandResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
