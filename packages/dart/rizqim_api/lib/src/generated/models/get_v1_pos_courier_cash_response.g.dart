// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_pos_courier_cash_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1PosCourierCashResponse _$GetV1PosCourierCashResponseFromJson(
  Map<String, dynamic> json,
) => GetV1PosCourierCashResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: (json['data'] as List<dynamic>)
      .map((e) => Data429.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$GetV1PosCourierCashResponseToJson(
  GetV1PosCourierCashResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
