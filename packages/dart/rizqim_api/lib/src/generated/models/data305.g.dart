// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data305.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data305 _$Data305FromJson(Map<String, dynamic> json) => Data305(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta2.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data305ToJson(Data305 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
