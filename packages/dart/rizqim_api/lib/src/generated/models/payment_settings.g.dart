// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment_settings.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PaymentSettings _$PaymentSettingsFromJson(Map<String, dynamic> json) =>
    PaymentSettings(
      cash: json['cash'],
      click: json['click'],
      payme: json['payme'],
      uzum: json['uzum'],
      paynet: json['paynet'],
      paylov: json['paylov'],
      deliveryFee: json['delivery_fee'],
      deliveryEnabled: json['delivery_enabled'] as bool?,
      deliveryBy: json['delivery_by'] == null
          ? null
          : DeliveryBy.fromJson(json['delivery_by'] as String),
      deliveryByOptions: (json['delivery_by_options'] as List<dynamic>?)
          ?.map((e) => e as String)
          .toList(),
      pickupEnabled: json['pickup_enabled'] as bool?,
      workingHours: json['working_hours'] == null
          ? null
          : WorkingHours5.fromJson(
              json['working_hours'] as Map<String, dynamic>,
            ),
      allowedMethods: (json['allowed_methods'] as List<dynamic>?)
          ?.map((e) => e as String)
          .toList(),
    );

Map<String, dynamic> _$PaymentSettingsToJson(PaymentSettings instance) =>
    <String, dynamic>{
      'cash': instance.cash,
      'click': instance.click,
      'payme': instance.payme,
      'uzum': instance.uzum,
      'paynet': instance.paynet,
      'paylov': instance.paylov,
      'delivery_fee': instance.deliveryFee,
      'delivery_enabled': instance.deliveryEnabled,
      'delivery_by': instance.deliveryBy,
      'delivery_by_options': instance.deliveryByOptions,
      'pickup_enabled': instance.pickupEnabled,
      'working_hours': instance.workingHours,
      'allowed_methods': instance.allowedMethods,
    };
