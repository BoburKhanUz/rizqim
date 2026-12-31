// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
