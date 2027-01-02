// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data301.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data301 _$Data301FromJson(Map<String, dynamic> json) => Data301(
  vouchers: (json['vouchers'] as List<dynamic>)
      .map((e) => Vouchers.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data301ToJson(Data301 instance) => <String, dynamic>{
  'vouchers': instance.vouchers,
  'meta': instance.meta,
};
