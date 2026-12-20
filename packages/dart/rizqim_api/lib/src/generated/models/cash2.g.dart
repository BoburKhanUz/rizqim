// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cash2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cash2 _$Cash2FromJson(Map<String, dynamic> json) => Cash2(
  enabled: json['enabled'] as bool?,
  merchantId: json['merchant_id'] as String?,
  serviceId: json['service_id'] as String?,
  secretKey: json['secret_key'] as String?,
);

Map<String, dynamic> _$Cash2ToJson(Cash2 instance) => <String, dynamic>{
  'enabled': instance.enabled,
  'merchant_id': instance.merchantId,
  'service_id': instance.serviceId,
  'secret_key': instance.secretKey,
};
