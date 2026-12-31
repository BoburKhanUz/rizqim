// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data365.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data365 _$Data365FromJson(Map<String, dynamic> json) => Data365(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data365ToJson(Data365 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
