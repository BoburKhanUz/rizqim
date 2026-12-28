// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data256.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data256 _$Data256FromJson(Map<String, dynamic> json) => Data256(
  voucher: Voucher.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data256ToJson(Data256 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
