// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data364.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data364 _$Data364FromJson(Map<String, dynamic> json) => Data364(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data364ToJson(Data364 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
