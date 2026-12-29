// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data508.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data508 _$Data508FromJson(Map<String, dynamic> json) => Data508(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data508ToJson(Data508 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
