// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data433.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data433 _$Data433FromJson(Map<String, dynamic> json) => Data433(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data433ToJson(Data433 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
