// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'get_v1_checkout_attempts_key_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

GetV1CheckoutAttemptsKeyResponse _$GetV1CheckoutAttemptsKeyResponseFromJson(
  Map<String, dynamic> json,
) => GetV1CheckoutAttemptsKeyResponse(
  success: json['success'] as bool,
  message: json['message'] as String,
  data: Data14.fromJson(json['data'] as Map<String, dynamic>),
);

Map<String, dynamic> _$GetV1CheckoutAttemptsKeyResponseToJson(
  GetV1CheckoutAttemptsKeyResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
