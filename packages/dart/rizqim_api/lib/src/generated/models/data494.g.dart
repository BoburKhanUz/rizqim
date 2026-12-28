// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data494.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data494 _$Data494FromJson(Map<String, dynamic> json) => Data494(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data494ToJson(Data494 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
