// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'last_check.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LastCheck _$LastCheckFromJson(Map<String, dynamic> json) => LastCheck(
  checkedAt: json['checked_at'] as String,
  vat: Vat.fromJson(json['vat'] as Map<String, dynamic>),
  mxik: Mxik.fromJson(json['mxik'] as Map<String, dynamic>),
);

Map<String, dynamic> _$LastCheckToJson(LastCheck instance) => <String, dynamic>{
  'checked_at': instance.checkedAt,
  'vat': instance.vat,
  'mxik': instance.mxik,
};
