// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data184.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data184 _$Data184FromJson(Map<String, dynamic> json) => Data184(
  vouchers: (json['vouchers'] as List<dynamic>)
      .map((e) => Vouchers.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data184ToJson(Data184 instance) => <String, dynamic>{
  'vouchers': instance.vouchers,
  'meta': instance.meta,
};
