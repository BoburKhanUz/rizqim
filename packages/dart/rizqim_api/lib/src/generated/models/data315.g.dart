// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data315.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data315 _$Data315FromJson(Map<String, dynamic> json) => Data315(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data315ToJson(Data315 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
