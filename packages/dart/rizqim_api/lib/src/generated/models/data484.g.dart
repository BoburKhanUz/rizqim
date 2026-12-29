// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data484.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data484 _$Data484FromJson(Map<String, dynamic> json) => Data484(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data484ToJson(Data484 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
