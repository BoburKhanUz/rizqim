// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data414.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data414 _$Data414FromJson(Map<String, dynamic> json) => Data414(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data414ToJson(Data414 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
