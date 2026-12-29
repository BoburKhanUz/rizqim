// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data326.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data326 _$Data326FromJson(Map<String, dynamic> json) => Data326(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data326ToJson(Data326 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
