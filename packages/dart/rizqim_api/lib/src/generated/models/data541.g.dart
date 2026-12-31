// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data541.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data541 _$Data541FromJson(Map<String, dynamic> json) => Data541(
  voucher: Voucher2.fromJson(json['voucher'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries14.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data541ToJson(Data541 instance) => <String, dynamic>{
  'voucher': instance.voucher,
  'entries': instance.entries,
};
