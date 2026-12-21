// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data300.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data300 _$Data300FromJson(Map<String, dynamic> json) => Data300(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta2.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data300ToJson(Data300 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
