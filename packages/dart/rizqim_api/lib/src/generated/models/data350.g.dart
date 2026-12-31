// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data350.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data350 _$Data350FromJson(Map<String, dynamic> json) => Data350(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data350ToJson(Data350 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
