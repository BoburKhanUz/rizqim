// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data349.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data349 _$Data349FromJson(Map<String, dynamic> json) => Data349(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data349ToJson(Data349 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
