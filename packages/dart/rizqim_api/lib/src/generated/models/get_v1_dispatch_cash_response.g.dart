// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_dispatch_cash_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1DispatchCashResponse _$GetV1DispatchCashResponseFromJson(
  Map<String, dynamic> json,
) => GetV1DispatchCashResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: (json['data'] as List<dynamic>)
      .map((e) => Data54.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$GetV1DispatchCashResponseToJson(
  GetV1DispatchCashResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
