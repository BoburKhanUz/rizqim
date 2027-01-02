// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data573.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data573 _$Data573FromJson(Map<String, dynamic> json) => Data573(
  user: User37.fromJson(json['user'] as Map<String, dynamic>),
  store: Store10.fromJson(json['store'] as Map<String, dynamic>),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches10.fromJson(e as Map<String, dynamic>))
      .toList(),
  linkedStores: (json['linked_stores'] as List<dynamic>)
      .map((e) => LinkedStores.fromJson(e as Map<String, dynamic>))
      .toList(),
  permissions: (json['permissions'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  features: Features.fromJson(json['features'] as Map<String, dynamic>),
  alert: Alert.fromJson(json['alert'] as Map<String, dynamic>),
  app: App.fromJson(json['app'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data573ToJson(Data573 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'branches': instance.branches,
  'linked_stores': instance.linkedStores,
  'permissions': instance.permissions,
  'features': instance.features,
  'alert': instance.alert,
  'app': instance.app,
  'server_time': instance.serverTime,
};
