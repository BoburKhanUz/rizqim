// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_order_refunds_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosOrderRefundsResponse _$GetV1PosOrderRefundsResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PosOrderRefundsResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: (json['data'] as List<dynamic>)
      .map((e) => Data449.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$GetV1PosOrderRefundsResponseToJson(
  GetV1PosOrderRefundsResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
