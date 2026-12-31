// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data526.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data526 _$Data526FromJson(Map<String, dynamic> json) => Data526(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data526ToJson(Data526 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
