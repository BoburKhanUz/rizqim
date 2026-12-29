// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data493.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data493 _$Data493FromJson(Map<String, dynamic> json) => Data493(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data493ToJson(Data493 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
